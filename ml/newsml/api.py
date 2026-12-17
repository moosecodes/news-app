"""HTTP API used by the Laravel app (see app/Services/MlClient.php).

    GET  /health    model names, embedding size, topic model version
    POST /embed     {"texts": [...], "kind": "passage" | "query"} -> vectors
    POST /classify  {"vectors": [[...], ...]} -> topic predictions

Only reachable inside the Docker network; never published to the internet.
"""

from __future__ import annotations

import os
from pathlib import Path
from typing import Literal

import numpy as np
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

from .embedder import Embedder, FastEmbedder
from .topics import TopicModel

MAX_TEXTS = 64
MAX_TEXT_CHARS = 2000
TOPIC_MODEL_PATH = Path(os.environ.get("TOPIC_MODEL_PATH", Path(__file__).parent.parent / "models" / "topics.json"))


class EmbedRequest(BaseModel):
    texts: list[str] = Field(min_length=1, max_length=MAX_TEXTS)
    kind: Literal["passage", "query"] = "passage"


class ClassifyRequest(BaseModel):
    vectors: list[list[float]] = Field(min_length=1, max_length=256)


def create_app(embedder: Embedder | None = None, topic_model_path: Path = TOPIC_MODEL_PATH) -> FastAPI:
    app = FastAPI(title="Cipher News ML", docs_url=None, redoc_url=None)
    state: dict = {"embedder": embedder, "topics": None}

    def get_embedder() -> Embedder:
        if state["embedder"] is None:
            state["embedder"] = FastEmbedder()
        return state["embedder"]

    if topic_model_path.exists():
        state["topics"] = TopicModel.load(topic_model_path)

    @app.get("/health")
    def health() -> dict:
        model = get_embedder()
        topics = state["topics"]
        return {
            "status": "ok",
            "embedding_model": model.name,
            "dim": model.dim,
            "topic_model": topics.version if topics else None,
        }

    @app.post("/embed")
    def embed(request: EmbedRequest) -> dict:
        model = get_embedder()
        texts = [text[:MAX_TEXT_CHARS] for text in request.texts]
        vectors = model.queries(texts) if request.kind == "query" else model.passages(texts)
        return {"model": model.name, "dim": model.dim, "vectors": np.round(vectors, 6).tolist()}

    @app.post("/classify")
    def classify(request: ClassifyRequest) -> dict:
        topics: TopicModel | None = state["topics"]
        if topics is None:
            raise HTTPException(503, "No topic model has been trained yet")
        vectors = np.array(request.vectors, dtype=np.float32)
        if vectors.shape[1] != topics.weights.shape[1]:
            raise HTTPException(422, f"Expected {topics.weights.shape[1]}-dimensional vectors")
        return {"model": topics.version, "predictions": topics.predict(vectors)}

    return app


app = create_app()

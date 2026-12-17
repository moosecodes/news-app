"""Sentence embeddings for articles and search queries.

Uses BAAI/bge-small-en-v1.5 through fastembed (ONNX Runtime, CPU only): 384
dimensions, about 130 MB on disk, fast enough for a small server. Vectors are
L2-normalized, so cosine similarity is a plain dot product.
"""

from __future__ import annotations

import hashlib
import os
from collections.abc import Sequence
from typing import Protocol

import numpy as np

MODEL_NAME = os.environ.get("EMBEDDING_MODEL", "BAAI/bge-small-en-v1.5")


class Embedder(Protocol):
    name: str
    dim: int

    def passages(self, texts: Sequence[str]) -> np.ndarray: ...

    def queries(self, texts: Sequence[str]) -> np.ndarray: ...


def _normalize(vectors: np.ndarray) -> np.ndarray:
    norms = np.linalg.norm(vectors, axis=1, keepdims=True)
    return (vectors / np.clip(norms, 1e-12, None)).astype(np.float32)


class FastEmbedder:
    """The production embedder. Queries get bge's retrieval instruction prefix."""

    def __init__(self, model_name: str = MODEL_NAME, cache_dir: str | None = None):
        from fastembed import TextEmbedding

        self.name = model_name
        self._model = TextEmbedding(model_name, cache_dir=cache_dir or os.environ.get("FASTEMBED_CACHE"))
        self.dim = len(self.passages(["dimension probe"])[0])

    def passages(self, texts: Sequence[str]) -> np.ndarray:
        return _normalize(np.array(list(self._model.passage_embed(list(texts)))))

    def queries(self, texts: Sequence[str]) -> np.ndarray:
        return _normalize(np.array(list(self._model.query_embed(list(texts)))))


class HashingEmbedder:
    """Deterministic bag-of-words embedder for tests and offline baselines.

    Each word is hashed to a dimension, so texts sharing words are similar.
    No model download, no semantics: a useful lower bound in evaluations.
    """

    def __init__(self, dim: int = 384):
        self.name = f"hashing-{dim}"
        self.dim = dim

    def _embed(self, texts: Sequence[str]) -> np.ndarray:
        out = np.zeros((len(texts), self.dim), dtype=np.float32)
        for row, text in enumerate(texts):
            for word in text.lower().split():
                word = word.strip(".,:;!?\"'()[]")
                if word:
                    digest = hashlib.md5(word.encode()).digest()
                    out[row, int.from_bytes(digest[:4], "little") % self.dim] += 1.0
        out[np.linalg.norm(out, axis=1) == 0, 0] = 1.0
        return _normalize(out)

    passages = _embed
    queries = _embed


def article_text(title: str, description: str | None) -> str:
    """The text embedded for an article. Keep in sync with NewsArticle::embeddingText()."""
    title = (title or "").strip()
    description = (description or "").strip()
    return f"{title}. {description}" if description else title

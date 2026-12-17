import numpy as np
from fastapi.testclient import TestClient

from newsml.api import create_app
from newsml.embedder import HashingEmbedder
from newsml.topics import TopicModel


def client(tmp_path, with_topics=True):
    path = tmp_path / ("topics.json" if with_topics else "missing.json")
    if with_topics:
        weights = np.zeros((2, 8), dtype=np.float32)
        weights[0, 0] = weights[1, 1] = 5.0
        TopicModel(["business", "sports"], weights, np.zeros(2), {"version": "test-1"}).save(path)
    return TestClient(create_app(HashingEmbedder(dim=8), topic_model_path=path))


def test_health_reports_models(tmp_path):
    body = client(tmp_path).get("/health").json()
    assert body == {"status": "ok", "embedding_model": "hashing-8", "dim": 8, "topic_model": "test-1"}


def test_embed_returns_normalized_vectors(tmp_path):
    body = client(tmp_path).post("/embed", json={"texts": ["Stocks rally", "Cup final"], "kind": "query"}).json()
    vectors = np.array(body["vectors"])
    assert vectors.shape == (2, 8)
    assert np.allclose(np.linalg.norm(vectors, axis=1), 1.0, atol=1e-4)


def test_embed_validates_input(tmp_path):
    c = client(tmp_path)
    assert c.post("/embed", json={"texts": []}).status_code == 422
    assert c.post("/embed", json={"texts": ["x"] * 65}).status_code == 422
    assert c.post("/embed", json={"texts": ["x"], "kind": "other"}).status_code == 422


def test_classify_predicts_labels(tmp_path):
    vectors = [[1, 0, 0, 0, 0, 0, 0, 0], [0, 1, 0, 0, 0, 0, 0, 0]]
    body = client(tmp_path).post("/classify", json={"vectors": vectors}).json()
    assert body["model"] == "test-1"
    assert [p["label"] for p in body["predictions"]] == ["business", "sports"]
    assert body["predictions"][0]["confidence"] > 0.9


def test_classify_rejects_wrong_dimensions_and_missing_model(tmp_path):
    assert client(tmp_path).post("/classify", json={"vectors": [[1, 0]]}).status_code == 422
    assert client(tmp_path, with_topics=False).post("/classify", json={"vectors": [[1] * 8]}).status_code == 503

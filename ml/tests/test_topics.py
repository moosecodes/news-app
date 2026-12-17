import numpy as np

from newsml.embedder import HashingEmbedder, article_text
from newsml.topics import TopicModel


def test_save_and_load_round_trip(tmp_path):
    model = TopicModel(
        ["a", "b", "c"], np.random.default_rng(0).normal(size=(3, 4)), np.array([0.1, 0.0, -0.1]), {"version": "v1"}
    )
    model.save(tmp_path / "m.json")
    loaded = TopicModel.load(tmp_path / "m.json")
    vectors = np.eye(4, dtype=np.float32)
    assert loaded.version == "v1"
    assert np.allclose(model.probabilities(vectors), loaded.probabilities(vectors), atol=1e-5)


def test_probabilities_sum_to_one():
    model = TopicModel(["a", "b"], np.array([[50.0, 0.0], [0.0, 50.0]]), np.zeros(2))
    probs = model.probabilities(np.array([[1.0, 0.0], [0.3, 0.7]], dtype=np.float32))
    assert np.allclose(probs.sum(axis=1), 1.0)
    assert model.predict(np.array([[1.0, 0.0]]))[0]["label"] == "a"


def test_hashing_embedder_is_deterministic_and_word_based():
    e = HashingEmbedder()
    a, b, c = e.passages(["Stocks rally on Fed", "stocks rally!", "Cup final tonight"])
    assert np.allclose(e.passages(["Stocks rally on Fed"])[0], a)
    assert a @ b > a @ c


def test_article_text():
    assert article_text("Title", "Desc") == "Title. Desc"
    assert article_text("Title", None) == "Title"

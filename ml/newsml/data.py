"""Loading the article snapshot and caching its embeddings.

The snapshot (data/articles.jsonl) is exported from production with
scripts/pull-data.sh. It is not committed: the article text belongs to the
publishers. Evaluation labels refer to articles by link.
"""

from __future__ import annotations

import hashlib
import json
from pathlib import Path

import numpy as np

from .embedder import Embedder, article_text

ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "data"


def clean_title(title: str) -> str:
    """Drops a trailing " - Source Name", as the site does (utils.js cleanTitle)."""
    i = title.rfind(" - ")
    return title[:i] if i > 0 and len(title) - i <= 45 else title


def load_articles(path: Path = DATA / "articles.jsonl") -> list[dict]:
    if not path.exists():
        raise SystemExit(f"{path} not found: run scripts/pull-data.sh first")
    return [json.loads(line) for line in path.read_text().splitlines() if line.strip()]


def texts(articles: list[dict]) -> list[str]:
    return [article_text(clean_title(a["title"] or ""), a.get("description")) for a in articles]


def embed_articles(articles: list[dict], embedder: Embedder) -> np.ndarray:
    """Embeds the articles, caching the result per model and snapshot."""
    all_texts = texts(articles)
    key = hashlib.sha1((embedder.name + "\n" + "\n".join(all_texts)).encode()).hexdigest()[:16]
    cache = DATA / f"embeddings-{key}.npy"
    if cache.exists():
        return np.load(cache)
    vectors = np.concatenate([embedder.passages(all_texts[i : i + 64]) for i in range(0, len(all_texts), 64)])
    DATA.mkdir(exist_ok=True)
    np.save(cache, vectors)
    return vectors


def load_jsonl(path: Path) -> list[dict]:
    return [json.loads(line) for line in path.read_text().splitlines() if line.strip()]

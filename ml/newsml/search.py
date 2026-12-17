"""Search ranking, mirrored by app/Services/SemanticSearch.php.

hybrid score = cosine(query, article) + KEYWORD_WEIGHT * share of query words
found in the title or description. Articles below MIN_SCORE are dropped unless
every query word matches (what the old keyword search would have returned).
"""

from __future__ import annotations

import re

import numpy as np

KEYWORD_WEIGHT = 0.1
MIN_SCORE = 0.6


def query_words(query: str) -> list[str]:
    return [w for w in re.sub(r"\s+", " ", query.strip().lower()).split(" ") if len(w) >= 2][:8]


def coverage(words: list[str], text: str) -> float:
    text = text.lower()
    return sum(w in text for w in words) / len(words) if words else 0.0


def rank_keyword(query: str, articles: list[dict]) -> list[int]:
    """The old search: every word must match; newest first."""
    words = query_words(query)
    hits = [
        i
        for i, a in enumerate(articles)
        if words and coverage(words, f"{a['title']} {a.get('description') or ''} {a.get('source_id') or ''}") == 1.0
    ]
    return sorted(hits, key=lambda i: (articles[i].get("publishedAt") or "", articles[i]["id"]), reverse=True)


def hybrid_scores(
    query: str, query_vector: np.ndarray, articles: list[dict], vectors: np.ndarray, keyword_weight: float
) -> tuple[np.ndarray, np.ndarray]:
    words = query_words(query)
    cosine = vectors @ query_vector
    cov = np.array([coverage(words, f"{a['title']} {a.get('description') or ''}") for a in articles])
    return cosine + keyword_weight * cov, cov


def rank_hybrid(
    query: str,
    query_vector: np.ndarray,
    articles: list[dict],
    vectors: np.ndarray,
    keyword_weight: float = KEYWORD_WEIGHT,
    min_score: float = MIN_SCORE,
) -> list[int]:
    scores, cov = hybrid_scores(query, query_vector, articles, vectors, keyword_weight)
    keep = (scores >= min_score) | (cov == 1.0)
    order = np.argsort(-scores, kind="stable")
    return [int(i) for i in order if keep[i]]

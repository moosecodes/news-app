"""Compares keyword, semantic and hybrid search on hand-written queries.

Each query in eval/search_queries.jsonl targets one article (by link) and was
written without copying the headline, the way a reader would describe it.
Off-topic queries (link null) should return little or nothing.

    python scripts/evaluate_search.py [--hashing]

Writes reports/search.md.
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from newsml.data import ROOT, embed_articles, load_articles, load_jsonl  # noqa: E402
from newsml.embedder import FastEmbedder, HashingEmbedder  # noqa: E402
from newsml.search import rank_hybrid, rank_keyword  # noqa: E402


def metrics(ranks: list[int | None]) -> dict:
    """ranks: 1-based position of the target, or None if not returned."""
    n = len(ranks)
    return {
        "R@1": sum(r is not None and r <= 1 for r in ranks) / n,
        "R@5": sum(r is not None and r <= 5 for r in ranks) / n,
        "R@10": sum(r is not None and r <= 10 for r in ranks) / n,
        "MRR": sum(1 / r for r in ranks if r) / n,
    }


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--hashing", action="store_true", help="use the bag-of-words baseline embedder")
    args = parser.parse_args()

    embedder = HashingEmbedder() if args.hashing else FastEmbedder()
    articles = load_articles()
    vectors = embed_articles(articles, embedder)
    by_link = {a["link"]: i for i, a in enumerate(articles)}

    labeled = load_jsonl(ROOT / "eval" / "search_queries.jsonl")
    queries = [q for q in labeled if q["link"] in by_link]
    off_topic = [q for q in labeled if q["link"] is None]
    missing = len([q for q in labeled if q["link"] and q["link"] not in by_link])
    qvecs = embedder.queries([q["query"] for q in queries + off_topic])

    systems = {"keyword (old)": lambda q, v: rank_keyword(q, articles)}
    for weight in (0.0, 0.05, 0.1, 0.2):
        systems[f"hybrid w={weight}"] = lambda q, v, w=weight: rank_hybrid(q, v, articles, vectors, w, min_score=-1)

    rows = []
    for name, rank in systems.items():
        ranks = []
        for q, v in zip(queries, qvecs, strict=False):
            ranking = rank(q["query"], v)
            target = by_link[q["link"]]
            ranks.append(ranking.index(target) + 1 if target in ranking else None)
        rows.append((name, metrics(ranks)))

    # Score of the target vs the best score for off-topic queries: picks MIN_SCORE.
    target_scores = [float(vectors[by_link[q["link"]]] @ v) for q, v in zip(queries, qvecs, strict=False)]
    off_scores = [float((vectors @ v).max()) for v in qvecs[len(queries) :]]

    lines = [
        "# Search evaluation",
        "",
        f"Embedder: `{embedder.name}`. Snapshot: {len(articles)} articles. "
        f"Queries: {len(queries)} with a target article"
        + (f" ({missing} skipped, target not in snapshot)" if missing else "")
        + f", {len(off_topic)} off-topic.",
        "",
        "R@k: share of queries whose target is in the top k. MRR: mean reciprocal rank.",
        "",
        "| System | R@1 | R@5 | R@10 | MRR |",
        "|---|---|---|---|---|",
    ]
    for name, m in rows:
        lines.append(f"| {name} | {m['R@1']:.2f} | {m['R@5']:.2f} | {m['R@10']:.2f} | {m['MRR']:.2f} |")
    lines += [
        "",
        "## Choosing the minimum score",
        "",
        f"Cosine of the target article: min {min(target_scores):.3f}, "
        f"10th percentile {np.percentile(target_scores, 10):.3f}, median {np.median(target_scores):.3f}.",
    ]
    if off_scores:
        lines.append(
            f"Best cosine for off-topic queries: max {max(off_scores):.3f}, median {np.median(off_scores):.3f}."
        )
    report = "\n".join(lines) + "\n"
    out = ROOT / "reports" / ("search-hashing.md" if args.hashing else "search.md")
    out.write_text(report)
    print(report)


if __name__ == "__main__":
    main()

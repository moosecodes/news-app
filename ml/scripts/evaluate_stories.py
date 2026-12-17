"""Chooses the similarity threshold for grouping articles into one story.

eval/story_pairs.jsonl holds hand-labeled pairs: "is this the same news
story?". Pairs were sampled from the snapshot by cosine similarity: every
pair at or above 0.78 ("high" stratum) and a random sample of pairs between
0.70 and 0.78 ("low"), which is weighted up to the size of its stratum.
Pairs below 0.70 are assumed to be different stories.

Precision matters more than recall here: wrongly merging two stories hides
one from the homepage, while missing a merge only shows a near-duplicate. So
the threshold maximizes F0.5.

    python scripts/evaluate_stories.py

Writes reports/stories.md.
"""

from __future__ import annotations

import json
import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from newsml.data import ROOT, embed_articles, load_articles, load_jsonl  # noqa: E402
from newsml.embedder import FastEmbedder  # noqa: E402


def f_beta(p: float, r: float, beta: float) -> float:
    return (1 + beta**2) * p * r / (beta**2 * p + r) if p + r else 0.0


def main() -> None:
    embedder = FastEmbedder()
    articles = load_articles()
    vectors = embed_articles(articles, embedder)
    by_link = {a["link"]: i for i, a in enumerate(articles)}

    pairs = [p for p in load_jsonl(ROOT / "eval" / "story_pairs.jsonl") if p["a"] in by_link and p["b"] in by_link]
    cos = np.array([float(vectors[by_link[p["a"]]] @ vectors[by_link[p["b"]]]) for p in pairs])
    same = np.array([p["same_story"] for p in pairs])

    # Weights come from the sampling design at labeling time, not from today's cosines.
    design = json.loads((ROOT / "eval" / "story_pairs.meta.json").read_text())
    low_total = design["low_stratum"]["pairs_in_snapshot"]
    low_sampled = design["low_stratum"]["labeled"]
    weights = np.array([low_total / low_sampled if p["stratum"] == "low" else 1.0 for p in pairs])

    rows = []
    for t in np.arange(0.70, 0.96, 0.01):
        pred = cos >= t
        tp = (weights * (pred & same)).sum()
        fp = (weights * (pred & ~same)).sum()
        fn = (weights * (~pred & same)).sum()
        p = tp / (tp + fp) if tp + fp else 1.0
        r = tp / (tp + fn) if tp + fn else 0.0
        rows.append((round(float(t), 2), p, r, f_beta(p, r, 0.5), f_beta(p, r, 1.0)))
    best = max(rows, key=lambda row: row[3])

    lines = [
        "# Story grouping evaluation",
        "",
        f"Embedder: `{embedder.name}`. Snapshot: {len(articles)} articles. "
        f"Labeled pairs: {len(pairs)} ({int(same.sum())} same story). "
        f"Low stratum: {low_sampled} of {low_total} pairs labeled.",
        "",
        f"**Chosen threshold: {best[0]:.2f}** (best F0.5: precision {best[1]:.2f}, recall {best[2]:.2f}).",
        "",
        "| Threshold | Precision | Recall | F0.5 | F1 |",
        "|---|---|---|---|---|",
    ]
    lines += [f"| {t:.2f} | {p:.2f} | {r:.2f} | {f05:.2f} | {f1:.2f} |" for t, p, r, f05, f1 in rows[::2]]
    report = "\n".join(lines) + "\n"
    (ROOT / "reports" / "stories.md").write_text(report)
    print(report)


if __name__ == "__main__":
    main()

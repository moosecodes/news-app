"""Trains the topic classifier and writes models/topics.json plus a report.

Training data: articles whose source labeled the topic (category_source =
"source": section RSS feeds and newsdata.io categories). The model is a
multinomial logistic regression on the article embeddings.

Evaluation is careful about two kinds of leakage:
  * near-duplicate articles (the same story from two feeds) are kept on the
    same side of every split, by grouping articles into stories first;
  * the model is used on articles from *other* outlets (newsapi.org), so a
    second test holds out one outlet entirely ("cross-source").

Compared against a majority-class baseline and TF-IDF + logistic regression
(words, no embeddings). The model is only saved if it beats TF-IDF.

    python scripts/train_topics.py [--force]
"""

from __future__ import annotations

import argparse
import sys
from collections import Counter
from datetime import UTC, datetime
from pathlib import Path

import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, confusion_matrix, f1_score
from sklearn.model_selection import StratifiedGroupKFold

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from newsml.data import ROOT, embed_articles, load_articles, texts  # noqa: E402
from newsml.embedder import FastEmbedder  # noqa: E402
from newsml.topics import TopicModel  # noqa: E402

# Same list as config/news.php "categories".
LABELS = ["business", "technology", "science", "health", "sports", "entertainment", "politics", "world", "crypto", "ai"]
STORY_THRESHOLD = 0.77  # same as the app (config/services.php ml.story_threshold)
C_VALUES = (0.5, 1.0, 2.0, 4.0, 8.0, 16.0)
CONFIDENCE_LEVELS = (0.3, 0.4, 0.5, 0.6, 0.7, 0.8)


def story_groups(vectors: np.ndarray) -> np.ndarray:
    """Connected components of the 'same story' graph (cosine >= threshold)."""
    n = len(vectors)
    parent = list(range(n))

    def find(i: int) -> int:
        while parent[i] != i:
            parent[i] = parent[parent[i]]
            i = parent[i]
        return i

    sims = vectors @ vectors.T
    for i, j in zip(*np.where(np.triu(sims, k=1) >= STORY_THRESHOLD), strict=True):
        parent[find(i)] = find(j)
    return np.array([find(i) for i in range(n)])


def embedding_model(c: float) -> LogisticRegression:
    return LogisticRegression(alpha=1.0 / c, max_iter=2000, class_weight="balanced")


def cross_validate(x, y, groups, fit_predict, folds: int = 5) -> np.ndarray:
    """Out-of-fold predictions with story-grouped, label-stratified folds."""
    pred = np.empty(len(y), dtype=object)
    for train, test in StratifiedGroupKFold(n_splits=folds, shuffle=True, random_state=42).split(x, y, groups):
        pred[test] = fit_predict(train, test)
    return pred


def tfidf_predict(docs: list[str], y: np.ndarray, train, test) -> np.ndarray:
    """Words-only baseline: TF-IDF of unigrams and bigrams, logistic regression."""
    vectorizer = TfidfVectorizer(ngram_range=(1, 2), min_df=2, sublinear_tf=True)
    model = LogisticRegression(alpha=0.1, max_iter=2000, class_weight="balanced")
    model.fit(vectorizer.fit_transform([docs[i] for i in train]), y[train])
    return model.predict(vectorizer.transform([docs[i] for i in test]))


def scores(y, pred) -> dict:
    return {"accuracy": accuracy_score(y, pred), "macro_f1": f1_score(y, pred, average="macro", labels=LABELS)}


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--force", action="store_true", help="save even if it does not beat the TF-IDF baseline")
    args = parser.parse_args()

    embedder = FastEmbedder()
    articles = load_articles()
    vectors_all = embed_articles(articles, embedder)
    keep = [i for i, a in enumerate(articles) if a.get("category_source") == "source" and a.get("category") in LABELS]
    labeled = [articles[i] for i in keep]
    x = vectors_all[keep]
    y = np.array([a["category"] for a in labeled])
    outlets = np.array([a.get("source_id") or "?" for a in labeled])
    groups = story_groups(x)
    docs = texts(labeled)
    counts = Counter(y)
    print(f"{len(y)} labeled articles in {len(set(groups))} stories: {dict(counts)}")

    # 1. Choose C by grouped cross-validation.
    by_c = {}
    for c in C_VALUES:
        pred = cross_validate(x, y, groups, lambda tr, te, c=c: embedding_model(c).fit(x[tr], y[tr]).predict(x[te]))
        by_c[c] = scores(y, pred)["macro_f1"]
    best_c = max(by_c, key=by_c.get)

    # 2. Compare with baselines on the same folds.
    majority = counts.most_common(1)[0][0]
    systems = {
        "majority class": cross_validate(x, y, groups, lambda tr, te: np.array([majority] * len(te))),
        "TF-IDF + logistic regression": cross_validate(x, y, groups, lambda tr, te: tfidf_predict(docs, y, tr, te)),
    }
    proba = np.zeros((len(y), len(LABELS)))
    for train, test in StratifiedGroupKFold(n_splits=5, shuffle=True, random_state=42).split(x, y, groups):
        model = embedding_model(best_c).fit(x[train], y[train])
        proba[np.ix_(test, [LABELS.index(c) for c in model.classes_])] = model.predict_proba(x[test])
    emb_pred = np.array([LABELS[i] for i in proba.argmax(axis=1)])
    systems[f"embeddings + logistic regression (C={best_c})"] = emb_pred
    results = {name: scores(y, pred) for name, pred in systems.items()}

    # 3. Cross-source: train without an outlet, test on that outlet only.
    cross = []
    for outlet, n in Counter(outlets).most_common():
        test = outlets == outlet
        # Single-topic outlets (Decrypt, Ars Technica AI...) are held out too: their
        # accuracy is how well the topic is recognized from an outlet never seen.
        if n < 10:
            continue
        model = embedding_model(best_c).fit(x[~test], y[~test])
        cross.append((outlet, int(n), scores(y[test], model.predict(x[test]))))

    # 4. Selective prediction: how accurate are confident predictions?
    confidence = proba.max(axis=1)
    selective = []
    for level in CONFIDENCE_LEVELS:
        mask = confidence >= level
        if mask.any():
            selective.append((level, mask.mean(), accuracy_score(y[mask], emb_pred[mask])))

    # 5. Fit on everything and save.
    final = embedding_model(best_c).fit(x, y)
    order = [list(final.classes_).index(label) for label in LABELS if label in final.classes_]
    labels = [final.classes_[i] for i in order]
    emb_scores = results[f"embeddings + logistic regression (C={best_c})"]
    tfidf_scores = results["TF-IDF + logistic regression"]
    now = datetime.now(UTC)
    version = f"topics-{now:%Y%m%d}-{len(y)}"
    model = TopicModel(
        labels=labels,
        weights=final.coef_[order],
        bias=final.intercept_[order],
        metadata={
            "version": version,
            "trained_at": now.isoformat(timespec="seconds"),
            "embedding_model": embedder.name,
            "training_articles": len(y),
            "label_counts": {label: counts[label] for label in labels},
            "C": best_c,
            "cv_macro_f1": round(emb_scores["macro_f1"], 4),
            "cv_accuracy": round(emb_scores["accuracy"], 4),
        },
    )

    cm = confusion_matrix(y, emb_pred, labels=LABELS)
    lines = [
        "# Topic classifier",
        "",
        f"Model `{version}`: logistic regression on `{embedder.name}` embeddings, trained on {len(y)} "
        f"source-labeled articles ({len(set(groups))} stories after grouping near-duplicates).",
        "",
        "Labels: " + ", ".join(f"{label} {counts[label]}" for label in LABELS) + ".",
        "",
        "## 5-fold cross-validation (grouped by story, stratified by label)",
        "",
        "| System | Accuracy | Macro F1 |",
        "|---|---|---|",
        *[f"| {name} | {s['accuracy']:.3f} | {s['macro_f1']:.3f} |" for name, s in results.items()],
        "",
        "Regularization strength C (= 1/alpha) chosen by macro F1: "
        + ", ".join(f"C={c}: {f:.3f}" for c, f in by_c.items())
        + ".",
        "",
        "## Cross-source: trained without the outlet, tested on it",
        "",
        "The model labels articles from outlets it never saw, so this is the realistic estimate.",
        "",
        "| Held-out outlet | Articles | Accuracy | Macro F1 |",
        "|---|---|---|---|",
        *[
            f"| {o} | {n} | {s['accuracy']:.3f} | "
            + (f"{s['macro_f1']:.3f}" if len(set(y[outlets == o])) >= 3 else "n/a (one topic)")
            + " |"
            for o, n, s in cross
        ],
        "",
        "## Confidence threshold",
        "",
        "Out-of-fold predictions kept at each confidence level. The app stores a predicted category only above",
        "`services.ml.category_min_confidence`.",
        "",
        "| Min confidence | Coverage | Accuracy |",
        "|---|---|---|",
        *[f"| {level:.1f} | {cov:.0%} | {acc:.3f} |" for level, cov, acc in selective],
        "",
        "## Confusion matrix (rows: true label, columns: predicted)",
        "",
        "| | " + " | ".join(label[:5] for label in LABELS) + " |",
        "|---|" + "---|" * len(LABELS),
        *[f"| {LABELS[i]} | " + " | ".join(str(v) for v in row) + " |" for i, row in enumerate(cm)],
        "",
    ]
    report = "\n".join(lines)
    (ROOT / "reports" / "topics.md").write_text(report)
    print(report)

    if emb_scores["macro_f1"] < tfidf_scores["macro_f1"] and not args.force:
        raise SystemExit("Not saved: the embedding model does not beat the TF-IDF baseline (use --force)")
    model.save(ROOT / "models" / "topics.json")
    print(f"Saved models/topics.json ({version})")


if __name__ == "__main__":
    main()

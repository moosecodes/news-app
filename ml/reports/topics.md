# Topic classifier

Model `topics-20261217-367`: logistic regression on `BAAI/bge-small-en-v1.5` embeddings, trained on 367 source-labeled articles (318 stories after grouping near-duplicates).

Labels: business 60, technology 18, science 37, health 58, sports 65, entertainment 33, politics 61, world 35.

## 5-fold cross-validation (grouped by story, stratified by label)

| System | Accuracy | Macro F1 |
|---|---|---|
| majority class | 0.177 | 0.038 |
| TF-IDF + logistic regression | 0.518 | 0.513 |
| embeddings + logistic regression (C=4.0) | 0.695 | 0.665 |

Regularization strength C (= 1/alpha) chosen by macro F1: C=0.5: 0.653, C=1.0: 0.661, C=2.0: 0.658, C=4.0: 0.665, C=8.0: 0.647, C=16.0: 0.640.

## Cross-source: trained without the outlet, tested on it

The model labels articles from outlets it never saw, so this is the realistic estimate.

| Held-out outlet | Articles | Accuracy | Macro F1 |
|---|---|---|---|
| BBC News | 230 | 0.343 | 0.323 |
| NPR | 71 | 0.634 | 0.621 |

## Confidence threshold

Out-of-fold predictions kept at each confidence level. The app stores a predicted category only above
`services.ml.category_min_confidence`.

| Min confidence | Coverage | Accuracy |
|---|---|---|
| 0.3 | 87% | 0.737 |
| 0.4 | 61% | 0.827 |
| 0.5 | 42% | 0.882 |
| 0.6 | 28% | 0.903 |
| 0.7 | 18% | 0.924 |
| 0.8 | 6% | 0.864 |

## Confusion matrix (rows: true label, columns: predicted)

| | busin | techn | scien | healt | sport | enter | polit | world |
|---|---|---|---|---|---|---|---|---|
| business | 37 | 5 | 3 | 2 | 1 | 2 | 9 | 1 |
| technology | 2 | 10 | 2 | 2 | 0 | 1 | 1 | 0 |
| science | 4 | 1 | 24 | 2 | 0 | 1 | 1 | 4 |
| health | 4 | 1 | 1 | 44 | 1 | 3 | 2 | 2 |
| sports | 3 | 0 | 1 | 1 | 60 | 0 | 0 | 0 |
| entertainment | 6 | 0 | 1 | 1 | 3 | 18 | 4 | 0 |
| politics | 6 | 1 | 0 | 1 | 1 | 5 | 41 | 6 |
| world | 0 | 1 | 3 | 3 | 1 | 3 | 3 | 21 |

# Topic classifier

Model `topics-20261217-632`: logistic regression on `BAAI/bge-small-en-v1.5` embeddings, trained on 632 source-labeled articles (483 stories after grouping near-duplicates).

Labels: business 77, technology 22, science 47, health 69, sports 100, entertainment 46, politics 83, world 53, crypto 85, ai 50.

## 5-fold cross-validation (grouped by story, stratified by label)

| System | Accuracy | Macro F1 |
|---|---|---|
| majority class | 0.158 | 0.027 |
| TF-IDF + logistic regression | 0.573 | 0.516 |
| embeddings + logistic regression (C=2.0) | 0.712 | 0.648 |

Regularization strength C (= 1/alpha) chosen by macro F1: C=0.5: 0.635, C=1.0: 0.643, C=2.0: 0.648, C=4.0: 0.640, C=8.0: 0.634, C=16.0: 0.614.

## Cross-source: trained without the outlet, tested on it

The model labels articles from outlets it never saw, so this is the realistic estimate.

| Held-out outlet | Articles | Accuracy | Macro F1 |
|---|---|---|---|
| BBC News | 293 | 0.375 | 0.270 |
| NPR | 97 | 0.433 | 0.355 |
| BBC Sport | 90 | 0.422 | n/a (one topic) |
| Decrypt | 35 | 0.743 | n/a (one topic) |
| Cointelegraph | 30 | 1.000 | n/a (one topic) |
| Ars Technica | 20 | 0.550 | n/a (one topic) |
| TechCrunch | 20 | 0.450 | n/a (one topic) |
| The Block | 20 | 1.000 | n/a (one topic) |
| MIT Technology Review | 10 | 0.500 | n/a (one topic) |

## Confidence threshold

Out-of-fold predictions kept at each confidence level. The app stores a predicted category only above
`services.ml.category_min_confidence`.

| Min confidence | Coverage | Accuracy |
|---|---|---|
| 0.3 | 74% | 0.809 |
| 0.4 | 50% | 0.877 |
| 0.5 | 33% | 0.933 |
| 0.6 | 21% | 0.940 |
| 0.7 | 9% | 0.948 |
| 0.8 | 1% | 0.714 |

## Confusion matrix (rows: true label, columns: predicted)

| | busin | techn | scien | healt | sport | enter | polit | world | crypt | ai |
|---|---|---|---|---|---|---|---|---|---|---|
| business | 39 | 4 | 4 | 5 | 0 | 3 | 9 | 2 | 4 | 7 |
| technology | 2 | 2 | 0 | 2 | 1 | 1 | 1 | 1 | 0 | 12 |
| science | 4 | 0 | 31 | 0 | 0 | 1 | 3 | 7 | 0 | 1 |
| health | 2 | 0 | 2 | 53 | 3 | 3 | 3 | 2 | 0 | 1 |
| sports | 1 | 0 | 1 | 2 | 93 | 1 | 1 | 1 | 0 | 0 |
| entertainment | 2 | 0 | 2 | 2 | 3 | 30 | 5 | 2 | 0 | 0 |
| politics | 5 | 0 | 0 | 2 | 1 | 4 | 60 | 10 | 0 | 1 |
| world | 0 | 0 | 6 | 2 | 1 | 3 | 7 | 33 | 0 | 1 |
| crypto | 0 | 5 | 0 | 0 | 0 | 0 | 1 | 0 | 75 | 4 |
| ai | 2 | 8 | 0 | 0 | 0 | 0 | 3 | 1 | 2 | 34 |

# Search evaluation

Embedder: `hashing-384`. Snapshot: 417 articles. Queries: 32 with a target article, 5 off-topic.

R@k: share of queries whose target is in the top k. MRR: mean reciprocal rank.

| System | R@1 | R@5 | R@10 | MRR |
|---|---|---|---|---|
| keyword (old) | 0.16 | 0.16 | 0.16 | 0.16 |
| hybrid w=0.0 | 0.47 | 0.69 | 0.72 | 0.55 |
| hybrid w=0.05 | 0.50 | 0.75 | 0.81 | 0.62 |
| hybrid w=0.1 | 0.66 | 0.78 | 0.81 | 0.71 |
| hybrid w=0.2 | 0.75 | 0.81 | 0.81 | 0.78 |

## Choosing the minimum score

Cosine of the target article: min 0.072, 10th percentile 0.103, median 0.306.
Best cosine for off-topic queries: max 0.483, median 0.283.

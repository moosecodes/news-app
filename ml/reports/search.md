# Search evaluation

Embedder: `BAAI/bge-small-en-v1.5`. Snapshot: 417 articles. Queries: 32 with a target article, 5 off-topic.

R@k: share of queries whose target is in the top k. MRR: mean reciprocal rank.

| System | R@1 | R@5 | R@10 | MRR |
|---|---|---|---|---|
| keyword (old) | 0.16 | 0.16 | 0.16 | 0.16 |
| hybrid w=0.0 | 1.00 | 1.00 | 1.00 | 1.00 |
| hybrid w=0.05 | 1.00 | 1.00 | 1.00 | 1.00 |
| hybrid w=0.1 | 1.00 | 1.00 | 1.00 | 1.00 |
| hybrid w=0.2 | 0.97 | 1.00 | 1.00 | 0.98 |

## Choosing the minimum score

Cosine of the target article: min 0.653, 10th percentile 0.687, median 0.768.
Best cosine for off-topic queries: max 0.569, median 0.519.

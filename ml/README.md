# Cipher News ML

The machine learning behind [news.moosecodes.net](https://news.moosecodes.net): semantic search, grouping
articles into stories, topic classification, recommendations, and AI summaries written with the OpenAI API.

## How it fits together

```
 news:fetch (every 3h)        news:enrich (every 5 min)                      website
 ─────────────────────        ─────────────────────────────────────          ──────────────────────
 NewsAPI, NewsData.io,  ───▶  1. embed new articles      ──▶ ML service ──▶  hybrid search
 BBC, NPR, AI, crypto RSS     2. group into stories           (this dir)      one card per story
 (RSS/newsdata give           3. predict missing topics                       topic labels
  topic labels)                                                               "For you" feed
                              news:digest (every 15 min, 07:00/17:00)
                              4. summarize multi-outlet stories ─▶ OpenAI API ─▶ story summaries
                              5. write the briefing                            briefing
```

- **ML service** (`newsml/api.py`): FastAPI in Docker, CPU only. Embeds text with
  [`BAAI/bge-small-en-v1.5`](https://huggingface.co/BAAI/bge-small-en-v1.5) through fastembed (ONNX Runtime, 384
  dimensions, about 200 MB RAM) and serves the topic classifier. Only reachable on the Docker network.
- **Laravel** owns the data: vectors are stored in MySQL next to each article (`app/Services/ArticleEnricher.php`),
  and similarity is computed in PHP (`app/Services/SemanticSearch.php`). At this scale (thousands of articles), a
  vector database would add moving parts without making anything faster.
- **Training and evaluation** run offline on a snapshot of production articles, and their reports are committed.

## Results

| Task | Method | Result | Report |
|---|---|---|---|
| Search | embedding cosine + 0.1 × keyword coverage | target article ranked first for 32/32 paraphrased queries; old keyword search found 5/32 | [search.md](reports/search.md) |
| Story grouping | cosine ≥ 0.80 within 72 hours | precision 0.93, recall 0.45 on 115 labeled pairs (raised from the best-F0.5 0.77, see below) | [stories.md](reports/stories.md) |
| Topic classification | logistic regression on embeddings, 8 topics | macro F1 0.665 (TF-IDF baseline 0.513); 88% accurate at the 0.5 confidence cutoff | [topics.md](reports/topics.md) |

Story threshold: the evaluation picks 0.77 (best F0.5), but production uses 0.80. In production, separate events on
the same topic (two IPL auction signings, 0.779) were grouped at 0.77, and an AI summary then mixed them. A missed
grouping only shows two cards, so precision matters more. Precision levels off around 0.92-0.93 from 0.78 up, so
0.80 keeps a margin without losing more recall than needed. After changing it, run `news:enrich --regroup`.

Caveats, honestly: the evaluation sets are small and were labeled by an AI assistant (Claude) during development,
with the sampling design recorded in `eval/story_pairs.meta.json`; review them before trusting the numbers. The
topic model generalizes poorly to an outlet it has never seen (0.34 accuracy with all BBC articles held out), which
is the main thing more data and more sources should improve.

## Recommendations and trending

- **For you** (`app/Services/Recommender.php`): the average embedding of a user's latest saves, compared with recent
  articles. One article per story and at most two per topic keep it varied. Computed on each visit; nothing about the
  user is stored beyond their saves.
- **Trending**: likes, saves and views over the last 3 days, decayed by age like Hacker News ranking:
  `(likes×2 + saves×3 + views) / (hours + 2)^1.5`.

There is not yet enough interaction data to evaluate either offline; the search click log and saves are collected for
that.

## AI summaries (OpenAI)

`app/Services/OpenAiNewsWriter.php`, calling the Chat Completions API with Laravel's HTTP client and strict
JSON-schema structured outputs.

- **Story summaries** only for stories covered by two or more outlets: most feeds give a one-sentence description, so
  "summarizing" a single article would only reword it. Rewritten when more outlets join.
- **Briefing** twice a day from the most-covered recent stories. Items that refer to a story it was not given are
  dropped, so it can only link to real articles.
- The prompt allows only facts in the outlets' headlines and descriptions, and the site labels the text as AI-written.
- Off unless `OPENAI_API_KEY` is set; `OPENAI_DAILY_SUMMARIES` caps cost.

## Datasets

- **Topic labels for free:** section RSS feeds (BBC Business, NPR Health, Decrypt for crypto, Ars Technica AI, …) and newsdata.io categories label every
  article they provide (`category_source = "source"`), about 350 per fetch. Only these are used for training;
  predictions are stored as `category_source = "model"`.
- **Search logs:** anonymous queries, shown results and clicks (`search_queries`, `search_clicks`), for future
  click-based evaluation.
- **Evaluation sets** in `eval/`: hand-written search queries (each describing an article without copying its
  headline, plus off-topic queries that should return nothing) and labeled "same story?" pairs.

Article text is not committed (it belongs to the publishers); evaluation files refer to articles by link.

## Methodology notes

- **No leakage between near-duplicates:** the same story from two feeds would inflate scores if one copy were in
  training and the other in testing. Cross-validation groups articles by story first (`StratifiedGroupKFold`).
- **Cross-source test:** the classifier labels articles from outlets it never trained on, so it is also tested with
  one outlet held out entirely.
- **Baselines:** majority class and TF-IDF + logistic regression. `train_topics.py` refuses to save a model that
  does not beat TF-IDF.
- **Precision over recall for stories:** merging two different stories hides one from the homepage, so the threshold
  maximizes F0.5. Pairs were sampled by similarity stratum and weighted back to the population.
- **Selective prediction:** low-confidence topics are left blank rather than shown wrong.
- **Models are data, not code:** `models/topics.json` holds labels, weights and training metadata as plain JSON. No
  pickles, and every retrain is a readable diff.

## Working on it

Everything runs in Docker; no local Python is needed.

```bash
# from the repository root
ml/scripts/pull-data.sh <ssh-host>          # production snapshot -> ml/data/articles.jsonl

cd ml
docker run --rm -it -v "$PWD":/w -w /w -v news-ml-fastembed:/fe -e FASTEMBED_CACHE=/fe python:3.12-slim bash
pip install -r requirements-dev.txt

python -m pytest                            # unit tests (no model download)
python scripts/evaluate_search.py           # -> reports/search.md
python scripts/evaluate_stories.py          # -> reports/stories.md
python scripts/train_topics.py              # -> models/topics.json + reports/topics.md
```

After retraining, commit `models/topics.json` and the report, release, then relabel old predictions on the server:
`sail artisan news:enrich --reclassify`.

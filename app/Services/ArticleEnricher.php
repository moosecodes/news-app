<?php

namespace App\Services;

use App\Models\NewsArticle;
use App\Models\StorySummary;
use App\Support\Vector;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The ML pipeline run after each fetch (news:enrich): embed new articles,
 * group them into stories, and predict a category for unlabeled ones. Each
 * step only touches articles that still need it, so it is safe to rerun.
 */
class ArticleEnricher
{
    private const BATCH = 32;

    public function __construct(private MlClient $ml)
    {
    }

    /** Embeds articles that have no embedding yet; returns how many. */
    public function embedPending(int $limit = 500): int
    {
        $pending = NewsArticle::query()
            ->whereNull('embedding')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'title', 'description']);

        foreach ($pending->chunk(self::BATCH) as $batch) {
            $batch = $batch->values();
            $result = $this->ml->embed($batch->map->embeddingText()->all());
            foreach ($batch as $i => $article) {
                NewsArticle::whereKey($article->id)->update([
                    'embedding' => Vector::pack($result['vectors'][$i]),
                    'embedding_model' => $result['model'],
                ]);
            }
        }

        return $pending->count();
    }

    /**
     * Gives each embedded article without a story the story of its most
     * similar article published within the window, if similar enough;
     * otherwise it starts a new story. Returns how many joined a story.
     */
    public function assignStories(): int
    {
        $pending = NewsArticle::query()
            ->whereNull('story_id')
            ->whereNotNull('embedding')
            ->orderBy('id')
            ->get(['id', 'embedding', 'embedding_model', 'publishedAt', 'created_at']);
        if ($pending->isEmpty()) {
            return 0;
        }

        $threshold = config('services.ml.story_threshold');
        $window = config('services.ml.story_window_hours') * 3600;

        // Candidates are filtered by publish time below; the query uses fetch
        // time with an extra window of slack because the two can differ.
        $since = $pending->min(fn (NewsArticle $a) => $this->time($a)) - 2 * $window;
        $candidates = NewsArticle::query()
            ->whereNotNull('story_id')
            ->whereNotNull('embedding')
            ->where('created_at', '>=', Carbon::createFromTimestamp($since))
            ->get(['id', 'story_id', 'embedding', 'embedding_model', 'publishedAt', 'created_at'])
            ->map(fn (NewsArticle $a) => $this->candidate($a, $a->story_id))
            ->all();

        $joined = 0;
        foreach ($pending as $article) {
            $vector = Vector::unpack($article->embedding);
            $time = $this->time($article);

            $best = null;
            $bestScore = $threshold;
            foreach ($candidates as $candidate) {
                if ($candidate['model'] !== $article->embedding_model || abs($candidate['time'] - $time) > $window) {
                    continue;
                }
                $score = Vector::dot($vector, $candidate['vector']);
                if ($score >= $bestScore) {
                    [$best, $bestScore] = [$candidate, $score];
                }
            }

            $storyId = $best['story_id'] ?? $article->id;
            $joined += $best !== null ? 1 : 0;
            NewsArticle::whereKey($article->id)->update(['story_id' => $storyId]);
            $candidates[] = $this->candidate($article, $storyId, $vector);
        }

        return $joined;
    }

    /**
     * Rebuilds every story with the current threshold, in one transaction,
     * and deletes the AI summaries of stories whose articles changed (they
     * are rewritten by news:digest). Returns [stories changed, summaries deleted].
     *
     * @return array{0: int, 1: int}
     */
    public function regroupStories(): array
    {
        return DB::transaction(function () {
            $before = $this->storyMembers();
            NewsArticle::whereNotNull('story_id')->update(['story_id' => null]);
            $this->assignStories();
            $after = $this->storyMembers();

            $changed = collect($before + $after)->keys()
                ->filter(fn ($id) => ($before[$id] ?? null) !== ($after[$id] ?? null));
            $deleted = StorySummary::whereIn('story_id', $changed)->delete();

            return [$changed->count(), $deleted];
        });
    }

    /** @return array<int, string> story_id => its article ids, sorted */
    private function storyMembers(): array
    {
        return NewsArticle::whereNotNull('story_id')->orderBy('id')->get(['id', 'story_id'])
            ->groupBy('story_id')
            ->map(fn ($articles) => $articles->pluck('id')->implode(','))
            ->all();
    }

    /**
     * Predicts a category for embedded articles their source did not label.
     * Low-confidence predictions are recorded (category_model, confidence)
     * but leave the category empty. Returns how many got a category.
     */
    public function classifyPending(int $limit = 500): int
    {
        $pending = NewsArticle::query()
            ->whereNull('category')
            ->whereNull('category_model')
            ->whereNotNull('embedding')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'embedding']);

        $labeled = 0;
        foreach ($pending->chunk(self::BATCH * 4) as $batch) {
            $batch = $batch->values();
            try {
                $result = $this->ml->classify($batch->map(fn ($a) => Vector::unpack($a->embedding))->all());
            } catch (RequestException $e) {
                if ($e->response->status() === 503) {
                    return $labeled; // No topic model trained yet.
                }
                throw $e;
            }

            foreach ($batch as $i => $article) {
                $prediction = $result['predictions'][$i];
                $confident = $prediction['confidence'] >= config('services.ml.category_min_confidence');
                NewsArticle::whereKey($article->id)->update([
                    'category' => $confident ? $prediction['label'] : null,
                    'category_source' => $confident ? 'model' : null,
                    'category_confidence' => $prediction['confidence'],
                    'category_model' => $result['model'],
                ]);
                $labeled += $confident ? 1 : 0;
            }
        }

        return $labeled;
    }

    private function candidate(NewsArticle $article, int $storyId, array $vector = null): array
    {
        return [
            'story_id' => $storyId,
            'model' => $article->embedding_model,
            'time' => $this->time($article),
            'vector' => $vector ?? Vector::unpack($article->embedding),
        ];
    }

    /** Publish time, or fetch time when the source gave none. */
    private function time(NewsArticle $article): int
    {
        $published = $article->publishedAt ? strtotime($article->publishedAt) : false;

        return $published ?: $article->created_at?->getTimestamp() ?? time();
    }
}

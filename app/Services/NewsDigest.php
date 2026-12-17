<?php

namespace App\Services;

use App\Models\Briefing;
use App\Models\NewsArticle;
use App\Models\StorySummary;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Chooses what the NewsWriter writes about and stores the results: summaries
 * of stories covered by several outlets, and the twice-daily briefing.
 */
class NewsDigest
{
    private const SUMMARIES_PER_RUN = 10;

    private const MAX_COVERAGE = 8;

    public function __construct(private NewsWriter $writer)
    {
    }

    /**
     * Summarizes recent multi-outlet stories that have no summary yet, or
     * whose summary was written before more outlets covered them. Stops at
     * the daily limit. Returns how many were written.
     */
    public function summarizeStories(): int
    {
        $left = config('services.anthropic.daily_summaries')
            - StorySummary::where('updated_at', '>=', now()->startOfDay())->count();
        $limit = min(self::SUMMARIES_PER_RUN, max(0, $left));

        $written = 0;
        foreach ($this->stories(now()->subHours(48), 50) as $story) {
            if ($written >= $limit) {
                break;
            }
            if ($story->sources < 2) {
                continue;
            }
            $existing = StorySummary::find($story->story_id);
            if ($existing && $existing->source_count >= $story->sources) {
                continue;
            }

            $coverage = $this->coverage($story->story_id);
            StorySummary::updateOrCreate(['story_id' => $story->story_id], [
                'summary' => $this->writer->summarizeStory($coverage->map(fn (NewsArticle $a) => [
                    'source' => $a->source_id ?? 'Unknown outlet',
                    'title' => $a->title,
                    'description' => $a->description,
                ])->all()),
                'source_count' => $story->sources,
                'article_ids' => $coverage->pluck('id')->all(),
                'model' => $this->writer->model(),
            ]);
            $written++;
        }

        return $written;
    }

    /** Writes the briefing for an edition such as "2026-12-17-morning". */
    public function writeBriefing(string $edition): Briefing
    {
        $stories = $this->stories(now()->subHours(24), 12)
            ->map(function ($story) {
                $lead = $this->coverage($story->story_id)->first();

                return $lead ? [
                    'story_id' => (int) $story->story_id,
                    'article_id' => $lead->id,
                    'sources' => (int) $story->sources,
                    'title' => $lead->title,
                    'description' => $lead->description,
                ] : null;
            })
            ->filter()
            ->keyBy('story_id');

        if ($stories->count() < 3) {
            throw new RuntimeException('Not enough recent stories for a briefing');
        }

        $written = $this->writer->briefing($stories->map(fn ($s) => collect($s)->except('article_id')->all())->values()->all(), $edition);

        // Keep only items about stories we gave, once each.
        $items = collect($written['items'])
            ->filter(fn ($item) => $stories->has($item['story_id']))
            ->unique('story_id')
            ->map(fn ($item) => [
                'story_id' => $item['story_id'],
                'article_id' => $stories[$item['story_id']]['article_id'],
                'text' => trim($item['text']),
            ])
            ->values();
        if ($items->count() < 3) {
            throw new RuntimeException('The briefing referred to too few of the given stories');
        }

        return Briefing::updateOrCreate(['edition' => $edition], [
            'title' => $written['title'],
            'items' => $items->all(),
            'model' => $this->writer->model(),
        ]);
    }

    public static function currentEdition(): string
    {
        $now = now();

        return $now->format('Y-m-d').'-'.($now->hour < 12 ? 'morning' : 'evening');
    }

    /**
     * Stories with an article published since $since: most outlets first,
     * then most engagement, then newest.
     */
    private function stories($since, int $limit): Collection
    {
        return NewsArticle::query()
            ->whereNotNull('story_id')
            ->where('publishedAt', '>=', $since->utc()->toIso8601ZuluString())
            ->groupBy('story_id')
            ->selectRaw('story_id, count(distinct source_id) as sources, sum(favs + saves + views) as engagement, max(publishedAt) as latest')
            ->orderByDesc('sources')
            ->orderByDesc('engagement')
            ->orderByDesc('latest')
            ->limit($limit)
            ->get();
    }

    /** One article per outlet, the story's first article first. */
    private function coverage(int $storyId): Collection
    {
        return NewsArticle::query()
            ->where('story_id', $storyId)
            ->orderByRaw('id = ? desc', [$storyId])
            ->orderBy('id')
            ->get(['id', 'source_id', 'title', 'description', 'image_url', 'link', 'publishedAt'])
            ->unique(fn (NewsArticle $a) => $a->source_id ?? 'article-'.$a->id)
            ->take(self::MAX_COVERAGE)
            ->values();
    }
}

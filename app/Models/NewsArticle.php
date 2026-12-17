<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NewsArticle extends Model
{
    use HasFactory;

    protected $fillable = [
        'favs',
        'views',
        'saves',
    ];

    // Binary, and of no use to the browser.
    protected $hidden = ['embedding'];

    /**
     * The text the ML service embeds: headline without the trailing
     * " - Source", then the description. Keep in sync with
     * ml/newsml/embedder.py article_text() and data.py clean_title().
     */
    public function embeddingText(): string
    {
        $title = trim((string) $this->title);
        $i = strrpos($title, ' - ');
        if ($i !== false && $i > 0 && strlen($title) - $i <= 45) {
            $title = substr($title, 0, $i);
        }
        $description = trim((string) $this->description);

        return $description === '' ? $title : "{$title}. {$description}";
    }

    /**
     * Trending: engagement in the last 3 days, decaying with age, like
     * Hacker News ranking: (likes*2 + saves*3 + views) / (hours + 2)^1.5.
     * Falls back to the most-liked articles when there is too little activity.
     */
    public static function trending(int $limit = 3): Collection
    {
        $now = now()->getTimestamp();
        $recent = static::query()
            ->where('created_at', '>=', now()->subDays(3))
            ->whereRaw('favs + saves + views > 0')
            ->get()
            ->sortByDesc(function (NewsArticle $a) use ($now) {
                $published = $a->publishedAt ? strtotime($a->publishedAt) : false;
                $hours = max(0, ($now - ($published ?: $a->created_at->getTimestamp())) / 3600);

                return ($a->favs * 2 + $a->saves * 3 + $a->views) / (($hours + 2) ** 1.5);
            })
            ->take($limit)
            ->values();

        if ($recent->count() >= $limit) {
            return $recent;
        }

        $fallback = static::query()
            ->whereNotIn('id', $recent->pluck('id'))
            ->orderByDesc('favs')
            ->orderByDesc('id')
            ->limit($limit - $recent->count())
            ->get();

        return $recent->concat($fallback)->values();
    }

    /**
     * Adds story_sources (how many different outlets covered the story) and
     * story_summary (AI summary across outlets, if written) to each article.
     */
    public static function withStoryCoverage(Collection $articles): Collection
    {
        $storyIds = $articles->pluck('story_id')->filter()->unique()->values();
        $coverage = $storyIds->isEmpty() ? collect() : static::query()
            ->whereIn('story_id', $storyIds)
            ->groupBy('story_id')
            ->selectRaw('story_id, count(distinct source_id) as sources')
            ->pluck('sources', 'story_id');

        $summaries = $storyIds->isEmpty() ? collect() : StorySummary::query()
            ->whereIn('story_id', $storyIds)
            ->pluck('summary', 'story_id');

        return $articles->each(fn (NewsArticle $article) => $article
            ->setAttribute('story_sources', (int) ($coverage[$article->story_id] ?? 1))
            ->setAttribute('story_summary', $summaries[$article->story_id] ?? null));
    }

    /**
     * Newest stories for the homepage, alternating between sources so one
     * source can't fill the page. Each source's stories are newest first (by
     * publish time, ISO 8601 strings), the source with the newest story leads,
     * and when a source runs out the others fill the remaining slots. Only one
     * article per story is shown.
     */
    public static function homepageMix(int $limit = 10): Collection
    {
        $bySource = static::query()
            ->whereNotNull('api_source')
            ->distinct()
            ->pluck('api_source')
            ->map(fn (string $source) => static::query()
                ->where('api_source', $source)
                ->orderByDesc('publishedAt')
                ->orderByDesc('id')
                // Extra rows replace articles skipped as repeats of a story.
                ->limit($limit * 3)
                ->get())
            ->sortByDesc(fn (Collection $articles) => $articles->first()?->publishedAt)
            ->values();

        $mixed = new Collection;
        $stories = [];
        for ($i = 0; $mixed->count() < $limit && $bySource->contains(fn ($a) => $a->has($i)); $i++) {
            foreach ($bySource as $articles) {
                if (! $articles->has($i) || $mixed->count() >= $limit) {
                    continue;
                }
                $story = $articles[$i]->story_id ?? 'article-'.$articles[$i]->id;
                if (! isset($stories[$story])) {
                    $stories[$story] = true;
                    $mixed->push($articles[$i]);
                }
            }
        }

        return static::withStoryCoverage($mixed);
    }
}

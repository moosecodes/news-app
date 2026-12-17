<?php

namespace App\Services;

use App\Models\NewsArticle;
use App\Models\User;
use App\Support\Vector;
use Illuminate\Database\Eloquent\Collection;

/**
 * "For you": recent articles closest in meaning to what the user saved.
 *
 * The user's taste is the average embedding of their latest saves, computed
 * on the fly (nothing is stored about them). Candidates are recent, unsaved
 * articles, one per story and at most two per topic, so the section doesn't
 * fill up with one kind of news.
 */
class Recommender
{
    private const PROFILE_SAVES = 50;

    private const WINDOW_HOURS = 72;

    private const MIN_SCORE = 0.55;

    private const PER_CATEGORY = 2;

    public function forUser(User $user, int $limit = 6): Collection
    {
        $saved = $user->savedArticles()
            ->whereNotNull('embedding')
            ->limit(self::PROFILE_SAVES)
            ->get(['news_articles.id', 'embedding', 'embedding_model', 'story_id']);
        if ($saved->isEmpty()) {
            return new Collection;
        }

        $model = $saved->first()->embedding_model;
        $profile = $this->normalizedMean($saved->where('embedding_model', $model)->map(
            fn (NewsArticle $a) => Vector::unpack($a->embedding),
        )->values()->all());

        $savedIds = $user->savedArticles()->pluck('news_articles.id')->all();
        $savedStories = $saved->pluck('story_id')->filter()->all();

        $scored = NewsArticle::query()
            ->where('embedding_model', $model)
            ->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->whereNotIn('id', $savedIds)
            ->get(['id', 'story_id', 'category', 'embedding'])
            ->map(fn (NewsArticle $a) => [$a, Vector::dot($profile, Vector::unpack($a->embedding))])
            ->filter(fn ($pair) => $pair[1] >= self::MIN_SCORE)
            ->sortByDesc(fn ($pair) => $pair[1]);

        $picked = [];
        $stories = array_fill_keys($savedStories, true);
        $categories = [];
        foreach ($scored as [$article, $score]) {
            $story = $article->story_id ?? 'article-'.$article->id;
            $category = $article->category ?? 'none';
            if (isset($stories[$story]) || ($categories[$category] ?? 0) >= self::PER_CATEGORY) {
                continue;
            }
            $stories[$story] = true;
            $categories[$category] = ($categories[$category] ?? 0) + 1;
            $picked[$article->id] = $score;
            if (count($picked) >= $limit) {
                break;
            }
        }

        $articles = NewsArticle::query()->whereIn('id', array_keys($picked))->get()->keyBy('id');

        return NewsArticle::withStoryCoverage(new Collection(
            array_values(array_filter(array_map(fn ($id) => $articles[$id] ?? null, array_keys($picked)))),
        ));
    }

    /** @param  float[][]  $vectors */
    private function normalizedMean(array $vectors): array
    {
        $sum = array_fill(0, count($vectors[0]), 0.0);
        foreach ($vectors as $vector) {
            foreach ($vector as $i => $value) {
                $sum[$i] += $value;
            }
        }
        $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $sum))) ?: 1.0;

        return array_map(fn ($x) => $x / $norm, $sum);
    }
}

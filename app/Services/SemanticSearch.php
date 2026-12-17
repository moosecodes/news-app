<?php

namespace App\Services;

use App\Models\NewsArticle;
use App\Support\Vector;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Hybrid search: meaning (embedding cosine) plus a small boost for query
 * words that literally appear. Mirrors ml/newsml/search.py, where the
 * weights and minimum score were evaluated (ml/reports/search.md).
 */
class SemanticSearch
{
    // Compare against the newest articles only; keeps memory and time bounded.
    private const MAX_CANDIDATES = 5000;

    public function __construct(private MlClient $ml)
    {
    }

    /** Throws if the ML service is unavailable; the caller falls back. */
    public function search(string $query, int $limit): Collection
    {
        $embedded = $this->ml->embed([$query], 'query', config('services.ml.search_timeout'));
        $queryVector = $embedded['vectors'][0];
        $words = self::words($query);

        $weight = config('services.ml.search_keyword_weight');
        $minScore = config('services.ml.search_min_score');

        $scores = [];
        NewsArticle::query()
            ->where('embedding_model', $embedded['model'])
            ->orderByDesc('id')
            ->limit(self::MAX_CANDIDATES)
            ->get(['id', 'title', 'description', 'embedding'])
            ->each(function (NewsArticle $article) use (&$scores, $queryVector, $words, $weight, $minScore) {
                $coverage = self::coverage($words, $article->title.' '.$article->description);
                $score = Vector::dot($queryVector, Vector::unpack($article->embedding)) + $weight * $coverage;
                if ($score >= $minScore || $coverage === 1.0) {
                    $scores[$article->id] = $score;
                }
            });

        arsort($scores);
        $ids = array_slice(array_keys($scores), 0, $limit);
        $articles = NewsArticle::query()->whereIn('id', $ids)->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn ($id) => $articles[$id] ?? null, $ids))));
    }

    /** @return string[] lowercase words of 2+ characters, at most 8 */
    public static function words(string $query): array
    {
        return Str::of(mb_strtolower($query))
            ->squish()
            ->explode(' ')
            ->filter(fn ($word) => mb_strlen($word) >= 2)
            ->take(8)
            ->values()
            ->all();
    }

    /** Share of the words that appear in the text, case-insensitively. */
    public static function coverage(array $words, string $text): float
    {
        if ($words === []) {
            return 0.0;
        }
        $text = mb_strtolower($text);
        $found = count(array_filter($words, fn ($word) => str_contains($text, $word)));

        return $found / count($words);
    }
}

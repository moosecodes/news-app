<?php

namespace App\Services;

use App\Models\NewsArticle;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls headlines from the news APIs and stores the ones not seen before.
 * Used by the scheduled news:fetch command and the /api/news/fetch endpoint.
 */
class NewsFetcher
{
    /**
     * Fetch every source once. A failing source is logged and skipped so the
     * others still run.
     *
     * @return array<string, int|null> new articles per source; null if it failed
     */
    public function fetch(): array
    {
        return [
            'newsapi.org' => $this->attempt('newsapi.org', fn () => $this->fetchNewsApi()),
            'newsdata.io' => $this->attempt('newsdata.io', fn () => $this->fetchNewsData()),
        ];
    }

    private function attempt(string $source, callable $fetch): ?int
    {
        try {
            return $fetch();
        } catch (Throwable $e) {
            Log::error("News fetch from {$source} failed", ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function fetchNewsApi(): int
    {
        $articles = Http::timeout(20)->get(config('services.newsapi.url'), [
            'country' => 'us',
            'apiKey' => config('services.newsapi.key'),
        ])->throw()->json('articles', []);

        $saved = 0;
        foreach ($articles as $item) {
            if (empty($item['title']) || empty($item['author']) || empty($item['content'])) {
                continue;
            }

            $saved += $this->store([
                'api_source' => 'newsapi.org',
                'source_id' => $item['source']['name'] ?? null,
                'title' => $item['title'],
                'link' => $item['url'] ?? null,
                'description' => $item['description'] ?? null,
                'content' => $item['content'],
                'publishedAt' => $item['publishedAt'] ?? null,
                'author' => $item['author'],
                'image_url' => $item['urlToImage'] ?? null,
            ]);
        }

        return $saved;
    }

    private function fetchNewsData(): int
    {
        $articles = Http::timeout(20)->get(config('services.newsdata.url'), [
            'apikey' => config('services.newsdata.key'),
            'country' => 'us',
            'category' => 'sports,health',
            'language' => 'en',
        ])->throw()->json('results', []);

        $saved = 0;
        foreach ($articles as $item) {
            if (empty($item['title']) || empty($item['link'])) {
                continue;
            }

            $saved += $this->store([
                'api_source' => 'newsdata.io',
                'source_id' => $item['source_id'] ?? null,
                'title' => $item['title'],
                'link' => $item['link'],
                'description' => $item['description'] ?? null,
                'content' => $item['content'] ?? null,
                'publishedAt' => $item['pubDate'] ?? null,
                'image_url' => $item['image_url'] ?? null,
                'language' => is_array($item['language'] ?? null) ? null : ($item['language'] ?? null),
            ]);
        }

        return $saved;
    }

    /** Saves the article unless one with the same title exists; returns 1 if saved. */
    private function store(array $attributes): int
    {
        if (NewsArticle::where('title', $attributes['title'])->exists()) {
            return 0;
        }

        $article = new NewsArticle;
        foreach ($attributes as $key => $value) {
            $article->{$key} = $value;
        }
        $article->save();

        return 1;
    }
}

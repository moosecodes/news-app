<?php

namespace App\Services;

use App\Models\NewsArticle;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Pulls headlines from the news APIs and RSS feeds and stores the ones not seen before.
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
            'rss' => config('news.rss.enabled')
                ? $this->attempt('rss', fn () => $this->fetchRss())
                : 0,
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
                'publishedAt' => $this->isoDate($item['publishedAt'] ?? null),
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
            'category' => $this->newsDataCategories(),
            'language' => 'en',
        ])->throw()->json('results', []);

        $saved = 0;
        foreach ($articles as $item) {
            // Field names differ between newsdata.io API v1 and v2; accept both.
            $link = $item['link'] ?? $item['url'] ?? null;
            if (empty($item['title']) || empty($link)) {
                continue;
            }

            $saved += $this->store([
                'api_source' => 'newsdata.io',
                'source_id' => $item['source_id'] ?? $item['source']['name'] ?? null,
                'title' => $item['title'],
                'link' => $link,
                'description' => $item['description'] ?? $item['meta_description'] ?? null,
                'content' => $this->unlessPaywalled($item['content'] ?? null),
                'publishedAt' => $this->isoDate($item['pubDate'] ?? $item['published_at'] ?? null),
                'image_url' => $item['image_url'] ?? $item['media']['image_url'] ?? null,
                'language' => is_array($item['language'] ?? null) ? null : ($item['language'] ?? null),
                'category' => $this->newsDataCategory($item['category'] ?? null),
            ]);
        }

        return $saved;
    }

    /**
     * The free plan allows five categories per request, so alternate between
     * the configured sets every three hours to collect labels for every topic.
     */
    private function newsDataCategories(): string
    {
        $sets = config('news.newsdata_category_sets');

        return $sets[intdiv(now()->hour, 3) % count($sets)];
    }

    /** First newsdata.io category that maps to one of ours ("top" says nothing). */
    private function newsDataCategory(mixed $categories): ?string
    {
        $map = config('news.newsdata_category_map');
        foreach ((array) $categories as $category) {
            if (is_string($category) && isset($map[strtolower($category)])) {
                return $map[strtolower($category)];
            }
        }

        return null;
    }

    /**
     * Section RSS feeds (BBC, NPR). Each feed is one category, which makes the
     * articles labeled training data. A failing feed is logged and skipped.
     */
    private function fetchRss(): int
    {
        $saved = 0;
        $failed = 0;
        $feeds = config('news.rss.feeds');

        foreach ($feeds as $feed) {
            try {
                $body = Http::timeout(20)
                    ->withUserAgent('CipherNews/1.0 (+https://news.moosecodes.net)')
                    ->get($feed['url'])->throw()->body();
                $saved += $this->storeRssItems($body, $feed);
            } catch (Throwable $e) {
                $failed++;
                Log::warning('RSS feed failed', ['url' => $feed['url'], 'error' => $e->getMessage()]);
            }
        }

        if ($feeds && $failed === count($feeds)) {
            throw new RuntimeException('Every RSS feed failed');
        }

        return $saved;
    }

    private function storeRssItems(string $body, array $feed): int
    {
        $xml = simplexml_load_string($body, options: LIBXML_NOCDATA | LIBXML_NONET);
        if ($xml === false || ! isset($xml->channel)) {
            throw new RuntimeException('Not an RSS feed');
        }

        $saved = 0;
        foreach ($xml->channel->item as $item) {
            $title = trim(html_entity_decode((string) $item->title, ENT_QUOTES | ENT_HTML5));
            $link = trim((string) $item->link);
            if ($title === '' || $link === '') {
                continue;
            }

            $media = $item->children('http://search.yahoo.com/mrss/');
            $dc = $item->children('http://purl.org/dc/elements/1.1/');

            $saved += $this->store([
                'api_source' => 'rss',
                'source_id' => $feed['source'],
                'title' => $title,
                'link' => $link,
                'description' => $this->plainText((string) $item->description),
                'publishedAt' => $this->isoDate((string) $item->pubDate ?: null),
                'author' => trim((string) $dc->creator) ?: null,
                'image_url' => $this->rssImage($media),
                'language' => 'en',
                'category' => $feed['category'],
            ]);
        }

        return $saved;
    }

    private function rssImage(SimpleXMLElement $media): ?string
    {
        $url = (string) ($media->thumbnail?->attributes()?->url ?? '')
            ?: (string) ($media->content?->attributes()?->url ?? '');

        // BBC thumbnails are 240px wide; the same image exists at 976px.
        return $url === '' ? null : str_replace('/ace/standard/240/', '/ace/standard/976/', $url);
    }

    private function plainText(string $html): ?string
    {
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));

        return $text === '' ? null : $text;
    }

    /** Stores dates as UTC ISO 8601 so they sort correctly across sources. */
    private function isoDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value, 'UTC')->utc()->toIso8601ZuluString();
        } catch (Throwable) {
            return null;
        }
    }

    /** Free plans return placeholder text such as "ONLY AVAILABLE IN PAID PLANS". */
    private function unlessPaywalled(?string $text): ?string
    {
        return $text !== null && str_contains(strtoupper($text), 'AVAILABLE IN PAID PLANS') ? null : $text;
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
        if ($article->category !== null) {
            $article->category_source = 'source';
        }
        $article->save();

        return 1;
    }
}

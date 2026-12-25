<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class NewsHealthTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $source, int $hoursAgo): void
    {
        $article = new NewsArticle;
        $article->title = "From {$source}";
        $article->api_source = $source;
        $article->save();
        NewsArticle::whereKey($article->id)->update(['created_at' => now()->subHours($hoursAgo)]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['news.rss.enabled' => true, 'news.health.stale_hours' => 12]);
        Cache::flush();
    }

    public function test_ok_when_every_source_has_recent_articles(): void
    {
        $this->article('newsapi.org', 2);
        $this->article('newsdata.io', 5);
        $this->article('rss', 1);
        $this->article('rss', 100);

        $this->getJson('/health/news')
            ->assertOk()
            ->assertJson(['status' => 'ok', 'stale_after_hours' => 12])
            ->assertJsonCount(3, 'sources')
            ->assertJsonPath('sources.2.source', 'rss')
            ->assertJsonPath('sources.2.ok', true);
    }

    public function test_stale_when_one_source_stops(): void
    {
        $this->article('newsapi.org', 2);
        $this->article('newsdata.io', 13);
        $this->article('rss', 1);

        $this->getJson('/health/news')
            ->assertOk()
            ->assertJsonPath('status', 'stale')
            ->assertJsonPath('sources.1.source', 'newsdata.io')
            ->assertJsonPath('sources.1.ok', false);
    }

    public function test_a_source_with_no_articles_is_stale(): void
    {
        $this->article('newsapi.org', 1);
        $this->article('rss', 1);

        $this->getJson('/health/news')
            ->assertJsonPath('status', 'stale')
            ->assertJsonPath('sources.1.newest_article_at', null)
            ->assertJsonPath('sources.1.hours_ago', null);
    }

    public function test_rss_is_only_expected_when_enabled(): void
    {
        config(['news.rss.enabled' => false]);
        $this->article('newsapi.org', 1);
        $this->article('newsdata.io', 1);

        $this->getJson('/health/news')
            ->assertJsonPath('status', 'ok')
            ->assertJsonCount(2, 'sources');
    }
}

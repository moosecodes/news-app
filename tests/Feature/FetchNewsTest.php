<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FetchNewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.newsapi.url' => 'https://newsapi.test/top-headlines',
            'services.newsdata.url' => 'https://newsdata.test/news',
        ]);
    }

    private function fakeSources(int $newsdataStatus = 200): void
    {
        Http::fake([
            'newsapi.test/*' => Http::response(['articles' => [
                [
                    'source' => ['name' => 'NPR'],
                    'author' => 'Reporter',
                    'title' => 'Headline one - NPR',
                    'url' => 'https://example.com/1',
                    'description' => 'Description',
                    'content' => 'Content',
                    'publishedAt' => '2026-12-16T10:00:00Z',
                    'urlToImage' => null,
                ],
                // Skipped: no author, like the original fetch logic.
                ['source' => ['name' => 'X'], 'author' => null, 'title' => 'No author', 'content' => 'c'],
            ]]),
            'newsdata.test/*' => Http::response(['results' => [
                [
                    'source_id' => 'cnn',
                    'title' => 'Headline two',
                    'link' => 'https://example.com/2',
                    'description' => null,
                    'content' => null,
                    'pubDate' => '2026-12-16 10:00:00',
                    'image_url' => null,
                    'language' => 'english',
                ],
            ]], $newsdataStatus),
        ]);
    }

    public function test_command_stores_new_articles_from_both_sources(): void
    {
        $this->fakeSources();

        $this->artisan('news:fetch')
            ->expectsOutput('newsapi.org: 1 new articles')
            ->expectsOutput('newsdata.io: 1 new articles')
            ->assertSuccessful();

        $this->assertSame(2, NewsArticle::count());
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'newsdata.test')
            && $request['category'] === 'top,business,technology,sports,health');
    }

    public function test_running_twice_does_not_duplicate_articles(): void
    {
        $this->fakeSources();

        $this->artisan('news:fetch')->assertSuccessful();
        $this->artisan('news:fetch')
            ->expectsOutput('newsapi.org: 0 new articles')
            ->assertSuccessful();

        $this->assertSame(2, NewsArticle::count());
    }

    public function test_one_failing_source_does_not_stop_the_other(): void
    {
        $this->fakeSources(newsdataStatus: 500);

        $this->artisan('news:fetch')
            ->expectsOutput('newsapi.org: 1 new articles')
            ->expectsOutput('newsdata.io: failed (see the log)')
            ->assertFailed();

        $this->assertSame(1, NewsArticle::count());
    }

    public function test_newsdata_api_v2_fields_are_mapped(): void
    {
        Http::fake([
            'newsapi.test/*' => Http::response(['articles' => []]),
            'newsdata.test/*' => Http::response(['status' => 'success', 'results' => [
                [
                    'title' => 'Nuggets and Blazers scuffle',
                    'meta_description' => 'Tempers flared.',
                    'content' => 'ONLY AVAILABLE IN PAID PLANS',
                    'url' => 'https://example.com/v2',
                    'published_at' => '2026-12-16T15:10:55Z',
                    'language' => 'english',
                    'media' => ['image_url' => 'https://example.com/v2.jpg', 'video_url' => null],
                    'source' => ['name' => 'Lufkindailynews', 'url' => 'https://lufkindailynews.com'],
                ],
            ]]),
        ]);

        $this->artisan('news:fetch')
            ->expectsOutput('newsdata.io: 1 new articles')
            ->assertSuccessful();

        $article = NewsArticle::where('api_source', 'newsdata.io')->sole();
        $this->assertSame('https://example.com/v2', $article->link);
        $this->assertSame('Lufkindailynews', $article->source_id);
        $this->assertSame('Tempers flared.', $article->description);
        $this->assertSame('2026-12-16T15:10:55Z', $article->publishedAt);
        $this->assertSame('https://example.com/v2.jpg', $article->image_url);
        $this->assertNull($article->content);
    }

    public function test_endpoint_queries_each_source_once(): void
    {
        $this->fakeSources();

        $this->getJson('/api/news/fetch')->assertOk();

        Http::assertSentCount(2);
    }

    public function test_fetch_is_scheduled_every_twelve_hours(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'news:fetch'));

        $this->assertCount(1, $events);
        $this->assertSame('0 6,18 * * *', $events->first()->expression);
    }
}

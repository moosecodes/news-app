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
            // RSS has its own tests below.
            'news.rss.feeds' => [],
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
                    'category' => ['top', 'business'],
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
    }

    public function test_newsdata_categories_are_stored_as_source_labels(): void
    {
        $this->fakeSources();

        $this->artisan('news:fetch')->assertSuccessful();

        $article = NewsArticle::where('api_source', 'newsdata.io')->sole();
        $this->assertSame('business', $article->category);
        $this->assertSame('source', $article->category_source);
        $this->assertNull(NewsArticle::where('api_source', 'newsapi.org')->sole()->category);
    }

    public function test_newsdata_category_sets_rotate_every_three_hours(): void
    {
        $this->fakeSources();

        $this->travelTo(now()->setTime(1, 0));
        $this->artisan('news:fetch');
        $this->travelTo(now()->setTime(4, 0));
        $this->artisan('news:fetch');

        $sent = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'newsdata.test'))
            ->map(fn ($pair) => $pair[0]['category'])
            ->values()
            ->all();
        $this->assertSame([
            'top,business,technology,sports,health',
            'science,entertainment,politics,world,environment',
        ], $sent);
    }

    private function rssFeed(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:dc="http://purl.org/dc/elements/1.1/">
            <channel><title>BBC News</title>
              <item>
                <title><![CDATA[Chipmaker shares jump]]></title>
                <description><![CDATA[<p>Shares rose &amp; kept rising.</p>]]></description>
                <link>https://www.bbc.co.uk/news/articles/abc</link>
                <pubDate>Thu, 17 Dec 2026 03:28:01 GMT</pubDate>
                <media:thumbnail width="240" height="134" url="https://ichef.bbci.co.uk/ace/standard/240/x.jpg"/>
                <dc:creator>A Writer</dc:creator>
              </item>
              <item><title></title><link>https://example.com/no-title</link></item>
            </channel></rss>
            XML;
    }

    public function test_rss_feeds_store_articles_labeled_with_the_feed_category(): void
    {
        config(['news.rss.feeds' => [
            ['source' => 'BBC News', 'category' => 'technology', 'url' => 'https://rss.test/tech.xml'],
        ]]);
        Http::fake([
            'newsapi.test/*' => Http::response(['articles' => []]),
            'newsdata.test/*' => Http::response(['results' => []]),
            'rss.test/*' => Http::response($this->rssFeed()),
        ]);

        $this->artisan('news:fetch')
            ->expectsOutput('rss: 1 new articles')
            ->assertSuccessful();

        $article = NewsArticle::where('api_source', 'rss')->sole();
        $this->assertSame('Chipmaker shares jump', $article->title);
        $this->assertSame('BBC News', $article->source_id);
        $this->assertSame('Shares rose & kept rising.', $article->description);
        $this->assertSame('2026-12-17T03:28:01Z', $article->publishedAt);
        $this->assertSame('A Writer', $article->author);
        $this->assertSame('https://ichef.bbci.co.uk/ace/standard/976/x.jpg', $article->image_url);
        $this->assertSame('technology', $article->category);
        $this->assertSame('source', $article->category_source);
    }

    public function test_a_failing_feed_is_skipped_but_all_failing_is_an_error(): void
    {
        config(['news.rss.feeds' => [
            ['source' => 'BBC News', 'category' => 'technology', 'url' => 'https://rss.test/ok.xml'],
            ['source' => 'NPR', 'category' => 'health', 'url' => 'https://rss.test/broken.xml'],
        ]]);
        Http::fake([
            'newsapi.test/*' => Http::response(['articles' => []]),
            'newsdata.test/*' => Http::response(['results' => []]),
            'rss.test/ok.xml' => Http::response($this->rssFeed()),
            'rss.test/broken.xml' => Http::response('not xml at all'),
        ]);
        $this->artisan('news:fetch')->expectsOutput('rss: 1 new articles')->assertSuccessful();

        config(['news.rss.feeds' => [
            ['source' => 'NPR', 'category' => 'health', 'url' => 'https://rss.test/broken.xml'],
        ]]);
        $this->artisan('news:fetch')->expectsOutput('rss: failed (see the log)')->assertFailed();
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

    public function test_fetch_is_scheduled_every_three_hours(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'news:fetch'));

        $this->assertCount(1, $events);
        $this->assertSame('0 */3 * * *', $events->first()->expression);
    }
}

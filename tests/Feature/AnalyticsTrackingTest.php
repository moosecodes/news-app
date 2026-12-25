<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Services\Analytics\Recorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';

    private function send(array $batch, array $headers = [])
    {
        $server = ['CONTENT_TYPE' => 'text/plain', 'HTTP_USER_AGENT' => self::BROWSER];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', '/api/t', [], [], [], $server, json_encode($batch));
    }

    public function test_counts_a_view_and_a_daily_visitor_without_consent(): void
    {
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'view' => true, 'referrer' => 'https://www.google.com/search?q=x'])
            ->assertNoContent();
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'view' => true, 'referrer' => 'https://google.com/'])
            ->assertNoContent();

        $row = DB::table('analytics_page_views')->first();
        $this->assertSame('google.com', $row->referrer);
        $this->assertSame(2, (int) $row->views);
        $this->assertSame(0, (int) $row->tracked_views);
        // Same IP and browser on the same day: one visitor.
        $this->assertSame(1, DB::table('analytics_visitors')->count());
        $this->assertNotSame('127.0.0.1', DB::table('analytics_visitors')->value('hash'));
    }

    public function test_internal_referrers_count_as_direct(): void
    {
        $this->send(['path' => '/dashboard', 'device' => 'mobile', 'view' => true, 'referrer' => 'http://localhost/']);

        $this->assertSame('', DB::table('analytics_page_views')->value('referrer'));
    }

    public function test_mouse_clicks_and_scroll_are_dropped_without_consent(): void
    {
        $this->send([
            'path' => '/', 'device' => 'desktop', 'consent' => false,
            'moves' => [[10, 20, 4]], 'clicks' => [[10, 20]], 'scroll' => 80,
        ]);

        $this->assertSame(0, DB::table('analytics_heatmap_cells')->count());
        $this->assertSame(0, DB::table('analytics_scroll_depths')->count());
    }

    public function test_consented_moves_and_clicks_are_added_up_per_cell(): void
    {
        $batch = ['path' => '/', 'device' => 'desktop', 'consent' => true, 'moves' => [[10, 20, 4], [11, 20, 1]], 'clicks' => [[10, 20]]];
        $this->send($batch + ['view' => true, 'tracked_view' => true]);
        $this->send($batch + ['scroll' => 57]);

        $this->assertSame(8, (int) DB::table('analytics_heatmap_cells')->where(['kind' => 'move', 'x' => 10, 'y' => 20])->value('hits'));
        $this->assertSame(2, (int) DB::table('analytics_heatmap_cells')->where(['kind' => 'move', 'x' => 11])->value('hits'));
        $this->assertSame(2, (int) DB::table('analytics_heatmap_cells')->where('kind', 'click')->value('hits'));
        $this->assertSame(5, (int) DB::table('analytics_scroll_depths')->value('bucket'));
        $this->assertSame(1, (int) DB::table('analytics_page_views')->value('tracked_views'));
    }

    public function test_allowing_tracking_mid_view_counts_the_view_as_opted_in(): void
    {
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'view' => true]);
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => true, 'tracked_view' => true, 'consent_choice' => 'granted']);
        // Without consent the flag means nothing.
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'tracked_view' => true]);

        $this->assertSame(1, (int) DB::table('analytics_page_views')->sum('views'));
        $this->assertSame(1, (int) DB::table('analytics_page_views')->sum('tracked_views'));
    }

    public function test_malformed_cells_are_skipped(): void
    {
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => true, 'moves' => [
            [100, 1, 1], [-1, 1, 1], [5, 999999, 1], [5, 5, 0], [5, 5, 5000], ['5', 5, 1], [5, 5], 'x', ['a' => 1, 'b' => 2, 'c' => 3], [5, 5, 2],
        ]]);

        $this->assertSame(1, DB::table('analytics_heatmap_cells')->count());
        $this->assertSame(2, (int) DB::table('analytics_heatmap_cells')->value('hits'));
    }

    public function test_link_clicks_are_counted_for_everyone(): void
    {
        $article = new NewsArticle;
        $article->title = 'Fed holds rates';
        $article->save();

        $links = [
            ['href' => 'https://example.com/story#top', 'label' => '  Fed   holds rates ', 'article_id' => $article->id],
            ['href' => 'http://localhost/dashboard?tab=saved', 'label' => 'Dashboard'],
            ['href' => 'event:save'],
            ['href' => 'javascript:alert(1)'],
            ['href' => 'event:<script>'],
        ];
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'links' => $links]);
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'links' => [$links[0]]]);

        $rows = DB::table('analytics_link_clicks')->pluck('clicks', 'href');
        $this->assertEquals(['https://example.com/story' => 2, '/dashboard' => 1, 'event:save' => 1], $rows->map(fn ($c) => (int) $c)->all());
        $this->assertSame('Fed holds rates', DB::table('analytics_link_clicks')->where('href', 'https://example.com/story')->value('label'));
        $this->assertSame($article->id, (int) DB::table('analytics_link_clicks')->where('href', 'https://example.com/story')->value('news_article_id'));
    }

    public function test_do_not_track_privacy_control_and_bots_record_nothing(): void
    {
        $batch = ['path' => '/', 'device' => 'desktop', 'consent' => true, 'view' => true, 'moves' => [[1, 1, 1]], 'links' => [['href' => 'event:x']]];

        $this->send($batch, ['DNT' => '1'])->assertNoContent();
        $this->send($batch, ['Sec-GPC' => '1'])->assertNoContent();
        $this->send($batch, ['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->assertNoContent();

        foreach (['analytics_page_views', 'analytics_visitors', 'analytics_heatmap_cells', 'analytics_link_clicks'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    public function test_admin_pages_and_garbage_are_ignored(): void
    {
        $this->send(['path' => '/admin/heatmap', 'device' => 'desktop', 'view' => true])->assertNoContent();
        $this->send(['path' => 'https://evil.example/', 'view' => true])->assertNoContent();
        $this->call('POST', '/api/t', [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertNoContent();

        $this->assertSame(0, DB::table('analytics_page_views')->count());
    }

    public function test_consent_choices_are_counted(): void
    {
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => true, 'consent_choice' => 'granted']);
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'consent_choice' => 'denied']);
        $this->send(['path' => '/', 'device' => 'desktop', 'consent' => false, 'consent_choice' => 'maybe']);

        $this->assertEquals(['granted' => 1, 'denied' => 1], DB::table('analytics_consents')->pluck('hits', 'choice')->map(fn ($h) => (int) $h)->all());
    }

    public function test_paths_with_ids_and_tokens_are_collapsed(): void
    {
        $this->assertSame('/reset-password/{token}', Recorder::normalizePath('/reset-password/a1b2c3d4e5f6g7h8i9j0k1l2?email=x'));
        $this->assertSame('/teams/{id}', Recorder::normalizePath('/teams/42'));
        $this->assertSame('/', Recorder::normalizePath('/#top'));
        $this->assertNull(Recorder::normalizePath('/admin'));
        $this->assertNull(Recorder::normalizePath('/api/t'));
        $this->assertNull(Recorder::normalizePath('relative'));
        $this->assertNull(Recorder::normalizePath('/caf%C3%A9 <b>'));
    }

    public function test_prune_deletes_old_counters_only(): void
    {
        DB::table('analytics_page_views')->insert([
            ['day' => now()->subDays(91)->toDateString(), 'path' => '/', 'device' => 'desktop', 'referrer' => '', 'views' => 3, 'tracked_views' => 0],
            ['day' => now()->subDays(5)->toDateString(), 'path' => '/', 'device' => 'desktop', 'referrer' => '', 'views' => 4, 'tracked_views' => 0],
        ]);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertSame(4, (int) DB::table('analytics_page_views')->value('views'));
        $this->assertSame(1, DB::table('analytics_page_views')->count());
    }

    public function test_disabled_analytics_records_nothing(): void
    {
        config(['analytics.enabled' => false]);

        $this->send(['path' => '/', 'device' => 'desktop', 'view' => true])->assertNoContent();

        $this->assertSame(0, DB::table('analytics_page_views')->count());
    }
}

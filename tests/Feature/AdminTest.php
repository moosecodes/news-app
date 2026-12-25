<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Admin\AnomalyDetector;
use App\Services\Admin\InsightWriter;
use App\Services\Analytics\Metrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.admin_emails' => ['boss@example.com']]);
        Http::fake(['*/health' => Http::response(['status' => 'ok', 'topic_model' => 'topics-test'])]);
        RateLimiter::clear('admin-insights');
    }

    private function admin(): User
    {
        return User::factory()->create(['email' => 'Boss@Example.com']);
    }

    private function seedTraffic(): void
    {
        $today = now()->toDateString();
        DB::table('analytics_page_views')->insert([
            ['day' => $today, 'path' => '/', 'device' => 'desktop', 'referrer' => '', 'views' => 10, 'tracked_views' => 4],
            ['day' => $today, 'path' => '/dashboard', 'device' => 'mobile', 'referrer' => 'news.ycombinator.com', 'views' => 2, 'tracked_views' => 0],
        ]);
        DB::table('analytics_visitors')->insert([['day' => $today, 'hash' => str_repeat('a', 64)], ['day' => $today, 'hash' => str_repeat('b', 64)]]);
        DB::table('analytics_heatmap_cells')->insert([
            ['day' => $today, 'path' => '/', 'device' => 'desktop', 'kind' => 'move', 'x' => 50, 'y' => 10, 'hits' => 40],
            ['day' => $today, 'path' => '/', 'device' => 'desktop', 'kind' => 'move', 'x' => 51, 'y' => 200, 'hits' => 8],
            ['day' => $today, 'path' => '/', 'device' => 'desktop', 'kind' => 'click', 'x' => 50, 'y' => 10, 'hits' => 3],
        ]);
        DB::table('analytics_link_clicks')->insert([
            'day' => $today, 'path' => '/', 'href_hash' => sha1('https://example.com/a'), 'href' => 'https://example.com/a',
            'label' => 'Story A', 'news_article_id' => null, 'clicks' => 7,
        ]);
        DB::table('analytics_scroll_depths')->insert([
            ['day' => $today, 'path' => '/', 'device' => 'desktop', 'bucket' => 3, 'hits' => 1],
            ['day' => $today, 'path' => '/', 'device' => 'desktop', 'bucket' => 10, 'hits' => 3],
        ]);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_other_users_get_a_404_everywhere(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin', '/admin/heatmap', '/admin/system', '/admin/insights', '/admin/heatmap/cells?path=/&device=desktop&kind=move&days=7'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/admin/insights')->assertNotFound();
    }

    public function test_admin_link_is_shared_only_with_admins(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('isAdmin', false));
        $this->actingAs($this->admin())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('isAdmin', true));
    }

    public function test_overview_shows_the_metrics(): void
    {
        $this->seedTraffic();

        $this->actingAs($this->admin())->get('/admin?days=7')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Overview')
                ->where('days', 7)
                ->where('metrics.totals.views', 12)
                ->where('metrics.totals.visitors', 2)
                // 48 samples of 250 ms over 4 opted-in views.
                ->where('metrics.totals.active_seconds_per_view', 3)
                ->where('metrics.links.0.label', 'Story A')
                ->where('metrics.links.0.clicks', 7)
                ->where('metrics.referrers.0.referrer', 'news.ycombinator.com')
                ->where('metrics.scroll.reach.4.share', 0.75)
                ->has('metrics.daily', 7)
                ->has('anomalies'));
    }

    public function test_an_unknown_range_falls_back_to_30_days(): void
    {
        $this->actingAs($this->admin())->get('/admin?days=5')
            ->assertInertia(fn (Assert $page) => $page->where('days', 30)->has('metrics.daily', 30));
    }

    public function test_heatmap_cells_are_summed_for_the_page(): void
    {
        $this->seedTraffic();
        $this->actingAs($this->admin());

        $this->get('/admin/heatmap')->assertInertia(fn (Assert $page) => $page->component('Admin/Heatmap')->where('paths', ['/']));

        $this->getJson('/admin/heatmap/cells?path=/&device=desktop&kind=move&days=30')
            ->assertOk()
            ->assertJson(['cells' => [[50, 10, 40], [51, 200, 8]], 'tracked_views' => 4, 'row_px' => 10]);

        $this->getJson('/admin/heatmap/cells?path=/&device=watch&kind=move&days=30')->assertUnprocessable();
    }

    public function test_system_page_reports_health_without_secrets(): void
    {
        config(['services.openai.key' => 'sk-secret-test-key', 'services.ml.url' => 'http://ml.test']);

        $response = $this->actingAs($this->admin())->get('/admin/system')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/System')
                ->where('system.services.ml.ok', true)
                ->where('system.services.ml.topic_model', 'topics-test')
                ->where('system.services.openai.enabled', true)
                ->has('system.database.rows.news_articles'));

        $this->assertStringNotContainsString('sk-secret-test-key', $response->getContent());
    }

    public function test_log_lines_are_shown_with_tokens_masked(): void
    {
        $log = storage_path('logs/laravel-admintest.log');
        file_put_contents($log, '['.now()->format('Y-m-d H:i:s').'] testing.ERROR: select * from sessions where id = yi96CZQyi2OkCpz0Yj7oZNBKDeHeBylvb1HaASuN limit 1'."\n");

        try {
            $this->actingAs($this->admin())->get('/admin/system')
                ->assertInertia(fn (Assert $page) => $page
                    ->where('system.logs.recent.0.message', 'select * from sessions where id = [redacted] limit 1'));
        } finally {
            @unlink($log);
        }
    }

    public function test_detector_flags_a_stale_source_and_a_traffic_spike(): void
    {
        $daily = [];
        for ($i = 29; $i >= 0; $i--) {
            $daily[] = ['day' => now()->subDays($i)->toDateString(), 'views' => $i === 1 ? 400 : 100 + ($i % 3), 'visitors' => 50];
        }
        $system = [
            'pipeline' => ['sources' => [
                ['source' => 'newsapi', 'latest' => now()->subHours(40)->toDateTimeString(), 'last_24h' => 0],
                ['source' => 'rss', 'latest' => now()->subHour()->toDateTimeString(), 'last_24h' => 90],
            ], 'awaiting_embedding' => 0, 'summaries_today' => 0, 'summaries_cap' => 40],
            'services' => ['ml' => ['enabled' => true, 'ok' => true]],
            'queue' => ['failed_24h' => 0],
            'logs' => ['errors_24h' => 0],
            'server' => ['disk_used_share' => 0.5],
            'app' => ['debug' => false, 'environment' => 'production'],
        ];

        $found = collect((new AnomalyDetector)->detect(['daily' => $daily, 'totals' => [], 'search' => []], $system));

        $this->assertSame('critical', $found->firstWhere('key', 'stale:newsapi')['severity']);
        $this->assertNull($found->firstWhere('key', 'stale:rss'));
        $this->assertNotNull($found->firstWhere('key', 'traffic-spike'));
        $this->assertSame('critical', $found->first()['severity']); // most severe first
    }

    public function test_detector_is_quiet_when_everything_is_normal(): void
    {
        $system = [
            'pipeline' => ['sources' => [], 'awaiting_embedding' => 0, 'summaries_today' => 1, 'summaries_cap' => 40],
            'services' => ['ml' => ['enabled' => true, 'ok' => true]],
            'queue' => ['failed_24h' => 0], 'logs' => ['errors_24h' => 0],
            'server' => ['disk_used_share' => 0.4], 'app' => ['debug' => false, 'environment' => 'production'],
        ];

        $this->assertSame([], (new AnomalyDetector)->detect(['daily' => [], 'totals' => [], 'search' => []], $system));
    }

    public function test_insights_are_written_from_counts_only(): void
    {
        config(['services.openai.key' => 'sk-test', 'services.openai.model' => 'gpt-test']);
        $this->seedTraffic();
        DB::table('search_queries')->insert(['query' => 'my private search', 'mode' => 'keyword', 'result_ids' => '[]', 'created_at' => now()]);

        $report = ['headline' => 'Quiet week.', 'findings' => [['area' => 'traffic', 'severity' => 'info', 'title' => 'Small sample', 'detail' => 'Only 12 views.']],
            'recommendations' => [['action' => 'Wait for more data', 'reason' => 'Too few views.']]];
        Http::fake([
            '*/health' => Http::response(['status' => 'ok']),
            'api.openai.com/*' => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($report)]]]]),
        ]);

        $this->actingAs($this->admin())->post('/admin/insights', ['days' => 7])->assertRedirect('/admin/insights');

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'chat/completions')) {
                return false;
            }
            $body = json_encode($request->data());

            return str_contains($body, 'Story A')
                && ! str_contains($body, 'my private search')
                && ! str_contains($body, str_repeat('a', 64))
                && ! str_contains($body, 'boss@example.com');
        });

        $this->get('/admin/insights')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Insights')
            ->where('insight.report.headline', 'Quiet week.')
            ->where('insight.days', 7)
            ->where('insight.model', 'gpt-test'));
    }

    public function test_insights_need_a_key_and_respect_the_daily_cap(): void
    {
        $this->actingAs($this->admin());
        config(['services.openai.key' => '']);
        $this->post('/admin/insights')->assertRedirect()->assertSessionHas('flash.banner', 'AI insights need OPENAI_API_KEY.');

        config(['services.openai.key' => 'sk-test', 'analytics.insights_daily_limit' => 1]);
        Http::fake([
            '*/health' => Http::response(['status' => 'ok']),
            'api.openai.com/*' => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['headline' => 'x', 'findings' => [], 'recommendations' => []])]]]]),
        ]);
        $this->post('/admin/insights')->assertRedirect('/admin/insights');
        $this->post('/admin/insights')->assertSessionHas('flash.banner');
        $this->assertSame(1, DB::table('admin_insights')->count());
    }

    public function test_attention_input_groups_mouse_time_by_page_height(): void
    {
        $this->seedTraffic();

        $writer = app(InsightWriter::class);
        $input = $writer->input(app(Metrics::class)->overview(7), ['app' => [], 'server' => [], 'pipeline' => [], 'queue' => [], 'logs' => [], 'services' => []], []);

        // y 10 (100 px) and y 200 (2000 px): bands 0-600 and 1800-2400.
        $this->assertEquals(['0-600px' => 0.833, '1800-2400px' => 0.167], $input['attention_by_page_height']['/']->all());
        $this->assertArrayNotHasKey('top_queries', $input['search']);
    }
}

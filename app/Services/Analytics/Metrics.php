<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** User-behavior numbers for the admin screen, over the last N days (today included). */
class Metrics
{
    public const RANGES = [7, 30, 90];

    public function overview(int $days): array
    {
        $from = now()->subDays($days - 1)->toDateString();
        $prevFrom = now()->subDays(2 * $days - 1)->toDateString();

        $views = (int) DB::table('analytics_page_views')->where('day', '>=', $from)->sum('views');
        $trackedViews = (int) DB::table('analytics_page_views')->where('day', '>=', $from)->sum('tracked_views');
        $visitors = DB::table('analytics_visitors')->where('day', '>=', $from)->count();
        $moveHits = (int) DB::table('analytics_heatmap_cells')->where('day', '>=', $from)->where('kind', 'move')->sum('hits');
        $consents = DB::table('analytics_consents')->where('day', '>=', $from)
            ->groupBy('choice')->selectRaw('choice, sum(hits) as hits')->pluck('hits', 'choice');
        $granted = (int) ($consents['granted'] ?? 0);
        $denied = (int) ($consents['denied'] ?? 0);

        return [
            'days' => $days,
            'totals' => [
                'views' => $views,
                'views_previous' => (int) DB::table('analytics_page_views')->whereBetween('day', [$prevFrom, $this->dayBefore($from)])->sum('views'),
                'visitors' => $visitors,
                'visitors_previous' => DB::table('analytics_visitors')->whereBetween('day', [$prevFrom, $this->dayBefore($from)])->count(),
                'views_per_visitor' => $visitors ? round($views / $visitors, 2) : null,
                // Seconds the mouse was over the page, per view, for visitors who accepted tracking.
                'active_seconds_per_view' => $trackedViews
                    ? round($moveHits * config('analytics.move_sample_ms') / 1000 / $trackedViews, 1) : null,
                'consent_granted' => $granted,
                'consent_denied' => $denied,
                'consent_rate' => $granted + $denied ? round($granted / ($granted + $denied), 3) : null,
            ],
            'daily' => $this->daily($from, $days),
            'pages' => DB::table('analytics_page_views')->where('day', '>=', $from)
                ->groupBy('path')->selectRaw('path, sum(views) as views')
                ->orderByDesc('views')->limit(10)->get()->map(fn ($r) => ['path' => $r->path, 'views' => (int) $r->views]),
            'devices' => DB::table('analytics_page_views')->where('day', '>=', $from)
                ->groupBy('device')->selectRaw('device, sum(views) as views')
                ->orderByDesc('views')->get()->map(fn ($r) => ['device' => $r->device, 'views' => (int) $r->views]),
            'referrers' => DB::table('analytics_page_views')->where('day', '>=', $from)->where('referrer', '!=', '')
                ->groupBy('referrer')->selectRaw('referrer, sum(views) as views')
                ->orderByDesc('views')->limit(8)->get()->map(fn ($r) => ['referrer' => $r->referrer, 'views' => (int) $r->views]),
            'links' => $this->links($from),
            'scroll' => $this->scrollReach($from),
            'search' => $this->search($from),
            'accounts' => [
                'users' => DB::table('users')->count(),
                'new_users' => DB::table('users')->where('created_at', '>=', $from)->count(),
                'saves' => DB::table('saved_articles')->where('created_at', '>=', $from)->count(),
            ],
        ];
    }

    /** Pages that have heatmap data, busiest first. */
    public function heatmapPaths(): array
    {
        return DB::table('analytics_heatmap_cells')
            ->groupBy('path')->selectRaw('path, sum(hits) as hits')
            ->orderByDesc('hits')->limit(50)->pluck('path')->all();
    }

    /** Summed cells for one page, device and kind: [[x, y, hits], ...]. */
    public function heatmap(string $path, string $device, string $kind, int $days): array
    {
        $from = now()->subDays($days - 1)->toDateString();
        $cells = DB::table('analytics_heatmap_cells')
            ->where(['path' => $path, 'device' => $device, 'kind' => $kind])
            ->where('day', '>=', $from)
            ->groupBy('x', 'y')->selectRaw('x, y, sum(hits) as hits')
            ->get()->map(fn ($r) => [(int) $r->x, (int) $r->y, (int) $r->hits]);

        $views = (int) DB::table('analytics_page_views')
            ->where(['path' => $path, 'device' => $device])->where('day', '>=', $from)->sum('tracked_views');

        return ['cells' => $cells, 'tracked_views' => $views, 'row_px' => config('analytics.row_px')];
    }

    private function daily(string $from, int $days): array
    {
        $views = DB::table('analytics_page_views')->where('day', '>=', $from)
            ->groupBy('day')->selectRaw('day, sum(views) as views')->pluck('views', 'day');
        $visitors = DB::table('analytics_visitors')->where('day', '>=', $from)
            ->groupBy('day')->selectRaw('day, count(*) as visitors')->pluck('visitors', 'day');

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $series[] = ['day' => $day, 'views' => (int) ($views[$day] ?? 0), 'visitors' => (int) ($visitors[$day] ?? 0)];
        }

        return $series;
    }

    private function links(string $from): array
    {
        $rows = DB::table('analytics_link_clicks')->where('day', '>=', $from)
            ->groupBy('href_hash')
            ->selectRaw('href_hash, max(href) as href, max(label) as label, max(news_article_id) as article_id, sum(clicks) as clicks')
            ->orderByDesc('clicks')->limit(15)->get();

        $titles = DB::table('news_articles')->whereIn('id', $rows->pluck('article_id')->filter())->pluck('title', 'id');

        return $rows->map(fn ($r) => [
            'href' => $r->href,
            'label' => $titles[$r->article_id] ?? ($r->label ?: (str_starts_with($r->href, 'event:')
                ? 'Button: '.str_replace(['-', '_'], ' ', substr($r->href, 6))
                : $r->href)),
            'external' => str_starts_with($r->href, 'http'),
            'clicks' => (int) $r->clicks,
        ])->all();
    }

    /** Share of tracked views that scrolled at least 0%, 10%, ... 100% down the page. */
    private function scrollReach(string $from): array
    {
        $buckets = DB::table('analytics_scroll_depths')->where('day', '>=', $from)
            ->groupBy('bucket')->selectRaw('bucket, sum(hits) as hits')->pluck('hits', 'bucket');
        $total = (int) $buckets->sum();

        $reach = [];
        $atLeast = $total;
        for ($b = 0; $b <= 10; $b++) {
            $reach[] = ['depth' => $b * 10, 'share' => $total ? round($atLeast / $total, 3) : 0];
            $atLeast -= (int) ($buckets[$b] ?? 0);
        }

        return ['views' => $total, 'reach' => $reach];
    }

    private function search(string $from): array
    {
        $searches = DB::table('search_queries')->where('created_at', '>=', $from);
        $count = (clone $searches)->count();
        $clicked = DB::table('search_clicks')->where('created_at', '>=', $from)->distinct()->count('search_query_id');

        return [
            'searches' => $count,
            'click_rate' => $count ? round($clicked / $count, 3) : null,
            'no_results' => (clone $searches)->where('result_ids', '[]')->count(),
            'top_queries' => (clone $searches)->selectRaw('lower(query) as q, count(*) as n')
                ->groupByRaw('lower(query)')->orderByDesc('n')->limit(10)->get()
                ->map(fn ($r) => ['query' => $r->q, 'count' => (int) $r->n]),
        ];
    }

    private function dayBefore(string $day): string
    {
        return Carbon::parse($day)->subDay()->toDateString();
    }
}

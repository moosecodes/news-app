<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAnalytics extends Command
{
    protected $signature = 'analytics:prune';

    protected $description = 'Delete analytics counters older than analytics.retention_days';

    public const TABLES = [
        'analytics_page_views', 'analytics_visitors', 'analytics_heatmap_cells',
        'analytics_link_clicks', 'analytics_scroll_depths', 'analytics_consents',
    ];

    public function handle(): int
    {
        $before = now()->subDays(config('analytics.retention_days'))->toDateString();
        $deleted = 0;
        foreach (self::TABLES as $table) {
            $deleted += DB::table($table)->where('day', '<', $before)->delete();
        }
        $deleted += DB::table('admin_insights')->where('created_at', '<', $before)->delete();

        $this->info("Deleted {$deleted} rows from before {$before}");

        return self::SUCCESS;
    }
}

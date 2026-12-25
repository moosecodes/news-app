<?php

namespace App\Services\Admin;

use App\Services\MlClient;
use App\Services\NewsWriter;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What the server and the news pipeline are doing, for the admin screen. Never includes secrets. */
class SystemStatus
{
    public function __construct(private MlClient $ml, private NewsWriter $writer)
    {
    }

    public function snapshot(): array
    {
        return [
            'app' => $this->app(),
            'server' => $this->server(),
            'database' => $this->database(),
            'queue' => $this->queue(),
            'pipeline' => $this->pipeline(),
            'services' => $this->services(),
            'logs' => $this->logs(),
        ];
    }

    private function app(): array
    {
        return [
            'version' => config('app.release') ?: 'development',
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'laravel' => Application::VERSION,
            'php' => PHP_VERSION,
            'timezone' => config('app.timezone'),
            'time' => now()->toIso8601String(),
        ];
    }

    private function server(): array
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        $memory = $this->meminfo();
        $uptime = @file_get_contents('/proc/uptime');
        $cpuinfo = @file_get_contents('/proc/cpuinfo');

        return [
            'disk_free_gb' => $free ? round($free / 1e9, 1) : null,
            'disk_total_gb' => $total ? round($total / 1e9, 1) : null,
            'disk_used_share' => $free && $total ? round(1 - $free / $total, 3) : null,
            'load' => function_exists('sys_getloadavg') ? array_map(fn ($l) => round($l, 2), sys_getloadavg() ?: []) : [],
            'cpus' => $cpuinfo ? substr_count($cpuinfo, "\nprocessor") + (str_starts_with($cpuinfo, 'processor') ? 1 : 0) : null,
            'memory_total_mb' => $memory['MemTotal'] ?? null,
            'memory_available_mb' => $memory['MemAvailable'] ?? null,
            'uptime_hours' => $uptime ? round((float) $uptime / 3600, 1) : null,
            'php_memory_limit' => ini_get('memory_limit'),
        ];
    }

    private function meminfo(): array
    {
        $info = @file_get_contents('/proc/meminfo');
        if (! $info) {
            return [];
        }
        preg_match_all('/^(\w+):\s+(\d+) kB$/m', $info, $m);

        return array_map(fn ($kb) => (int) round($kb / 1024), array_combine($m[1], $m[2]));
    }

    private function database(): array
    {
        $driver = DB::connection()->getDriverName();
        $size = null;
        if ($driver === 'mysql') {
            $size = DB::selectOne('select sum(data_length + index_length) as bytes from information_schema.tables where table_schema = database()')?->bytes;
        }

        $tables = [];
        foreach (['news_articles', 'users', 'saved_articles', 'story_summaries', 'search_queries', 'analytics_heatmap_cells', 'analytics_link_clicks'] as $table) {
            $tables[$table] = DB::table($table)->count();
        }

        return ['driver' => $driver, 'size_mb' => $size ? round($size / 1e6, 1) : null, 'rows' => $tables];
    }

    private function queue(): array
    {
        $failed = DB::table('failed_jobs');
        $last = (clone $failed)->latest('failed_at')->first();

        return [
            'connection' => config('queue.default'),
            'failed_total' => (clone $failed)->count(),
            'failed_24h' => (clone $failed)->where('failed_at', '>=', now()->subDay())->count(),
            'last_failure' => $last ? [
                'at' => $last->failed_at,
                'error' => mb_substr(preg_replace('/[A-Za-z0-9_\-]{24,}/', '[redacted]', strtok((string) $last->exception, "\n")), 0, 200),
            ] : null,
        ];
    }

    private function pipeline(): array
    {
        $sources = DB::table('news_articles')
            ->groupBy('api_source')
            ->selectRaw('api_source, max(created_at) as latest, sum(case when created_at >= ? then 1 else 0 end) as last_24h', [now()->subDay()])
            ->get()
            ->map(fn ($r) => ['source' => $r->api_source ?? 'unknown', 'latest' => $r->latest, 'last_24h' => (int) $r->last_24h]);

        return [
            'sources' => $sources,
            'awaiting_embedding' => DB::table('news_articles')->whereNull('embedding')
                ->where('created_at', '<', now()->subMinutes(30))->where('created_at', '>=', now()->subDays(3))->count(),
            'summaries_today' => DB::table('story_summaries')->where('updated_at', '>=', now()->startOfDay())->count(),
            'summaries_cap' => (int) config('services.openai.daily_summaries'),
            'latest_briefing' => DB::table('briefings')->max('created_at'),
        ];
    }

    private function services(): array
    {
        $ml = ['enabled' => $this->ml->enabled(), 'ok' => null];
        if ($ml['enabled']) {
            try {
                $health = $this->ml->health();
                $ml = ['enabled' => true, 'ok' => true] + array_intersect_key($health, array_flip(['embedding_model', 'topic_model', 'status']));
            } catch (Throwable $e) {
                $ml = ['enabled' => true, 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 160)];
            }
        }

        return [
            'ml' => $ml,
            'openai' => ['enabled' => $this->writer->enabled(), 'model' => $this->writer->model()],
        ];
    }

    /** Errors in the last 24 hours, read from the end of the Laravel log. */
    private function logs(): array
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        $since = now()->subDay();
        $errors = 0;
        $recent = [];
        foreach (array_slice($files, 0, 2) as $file) {
            $handle = @fopen($file, 'r');
            if (! $handle) {
                continue;
            }
            $size = filesize($file);
            fseek($handle, max(0, $size - 2_000_000));
            $tail = stream_get_contents($handle);
            fclose($handle);

            preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $tail, $m, PREG_SET_ORDER);
            foreach ($m as [, $at, $level, $message]) {
                if (strtotime($at) < $since->getTimestamp()) {
                    continue;
                }
                $errors++;
                // Session ids, API keys and tokens in a log line would be credentials on screen.
                $message = preg_replace('/[A-Za-z0-9_\-]{24,}/', '[redacted]', $message);
                $recent[] = ['at' => $at, 'level' => strtolower($level), 'message' => mb_substr($message, 0, 200)];
            }
        }
        usort($recent, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return ['errors_24h' => $errors, 'recent' => array_slice($recent, 0, 5)];
    }
}

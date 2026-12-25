<?php

namespace App\Services\Admin;

use App\Services\Analytics\Metrics;
use App\Services\OpenAiClient;
use Illuminate\Support\Facades\DB;

/**
 * Asks OpenAI to read the aggregated metrics, the system snapshot and the
 * detected anomalies, and write a short report for the site's owner. Only
 * counts are sent: no IP addresses, visitor hashes, search queries or log lines.
 */
class InsightWriter
{
    private const SYSTEM = <<<'TXT'
        You are the analyst for Cipher News, a small news aggregator, writing for its owner. You receive
        aggregated, anonymous usage counts, heatmap summaries, system health and a list of anomalies found by
        fixed rules. Use only these numbers: never invent figures, and when a cause is not shown by the data,
        say "possibly". Say plainly when the sample is too small to conclude anything. Cover every critical or
        warning anomaly. Prefer concrete, checkable recommendations about the site's layout, content or
        operations. Plain English, no hype, no markdown.
        TXT;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'headline' => ['type' => 'string'],
            'findings' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'area' => ['type' => 'string', 'enum' => ['traffic', 'engagement', 'content', 'search', 'system']],
                        'severity' => ['type' => 'string', 'enum' => ['info', 'warning', 'critical']],
                        'title' => ['type' => 'string'],
                        'detail' => ['type' => 'string'],
                    ],
                    'required' => ['area', 'severity', 'title', 'detail'],
                    'additionalProperties' => false,
                ],
            ],
            'recommendations' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['action' => ['type' => 'string'], 'reason' => ['type' => 'string']],
                    'required' => ['action', 'reason'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['headline', 'findings', 'recommendations'],
        'additionalProperties' => false,
    ];

    public function __construct(private OpenAiClient $openAi, private Metrics $metrics)
    {
    }

    public function enabled(): bool
    {
        return $this->openAi->enabled();
    }

    /** Writes, stores and returns a report: ['id', 'report', 'anomalies', 'model', 'days', 'created_at']. */
    public function write(int $days, array $system, array $anomalies): array
    {
        $input = $this->input($this->metrics->overview($days), $system, $anomalies);

        $report = $this->openAi->json(
            'admin_insights',
            self::SYSTEM."\n\nWrite a headline (one sentence), 3 to 8 findings, most important first, each 1-3 sentences, and 2 to 5 recommendations.",
            'Data for the last '.$days.' days, as JSON:'."\n\n".json_encode($input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            self::SCHEMA,
            maxTokens: 6000,
        );

        $row = [
            'model' => $this->openAi->model(),
            'days' => $days,
            'report' => json_encode($report),
            'anomalies' => json_encode($anomalies),
            'created_at' => now(),
        ];
        $id = DB::table('admin_insights')->insertGetId($row);

        return ['id' => $id, 'report' => $report, 'anomalies' => $anomalies] + array_intersect_key($row, array_flip(['model', 'days', 'created_at']));
    }

    public static function latest(): ?array
    {
        $row = DB::table('admin_insights')->latest('created_at')->latest('id')->first();

        return $row ? [
            'id' => $row->id,
            'model' => $row->model,
            'days' => $row->days,
            'report' => json_decode($row->report, true),
            'anomalies' => json_decode($row->anomalies, true),
            'created_at' => $row->created_at,
        ] : null;
    }

    /** The JSON the model reads. Exposed for tests: it must never carry personal data. */
    public function input(array $metrics, array $system, array $anomalies): array
    {
        return [
            'totals' => $metrics['totals'],
            'daily' => $metrics['daily'],
            'pages' => $metrics['pages'],
            'devices' => $metrics['devices'],
            'referrers' => $metrics['referrers'],
            'top_links' => collect($metrics['links'])->map(fn ($l) => [
                'label' => $l['label'],
                'goes_to' => $l['external'] ? parse_url($l['href'], PHP_URL_HOST) : $l['href'],
                'clicks' => $l['clicks'],
            ]),
            'scroll_reach' => $metrics['scroll'],
            'search' => array_diff_key($metrics['search'], ['top_queries' => true]),
            'accounts' => $metrics['accounts'],
            'attention_by_page_height' => $this->attention($metrics['days']),
            'system' => [
                'version' => $system['app']['version'] ?? null,
                'server' => array_intersect_key($system['server'] ?? [], array_flip(['disk_used_share', 'load', 'cpus', 'memory_total_mb', 'memory_available_mb'])),
                'pipeline' => $system['pipeline'] ?? [],
                'failed_jobs_24h' => $system['queue']['failed_24h'] ?? null,
                'errors_24h' => $system['logs']['errors_24h'] ?? null,
                'ml_service_ok' => $system['services']['ml']['ok'] ?? null,
            ],
            'anomalies' => $anomalies,
        ];
    }

    /** For the busiest pages on desktop: share of mouse time in each 600 px band from the top. */
    private function attention(int $days): array
    {
        $from = now()->subDays($days - 1)->toDateString();
        $band = intdiv(600, config('analytics.row_px'));
        // Integer division: y and $band are integers in SQLite, MySQL needs div.
        $expr = DB::connection()->getDriverName() === 'mysql' ? "y div {$band}" : "y / {$band}";

        $rows = DB::table('analytics_heatmap_cells')
            ->where('day', '>=', $from)->where('kind', 'move')->where('device', 'desktop')
            ->groupBy('path')->groupByRaw($expr)
            ->selectRaw("path, {$expr} as band, sum(hits) as hits")
            ->get();

        return $rows->groupBy('path')
            ->sortByDesc(fn ($r) => $r->sum('hits'))->take(3)
            ->map(function ($bands) {
                $total = $bands->sum('hits');

                return $bands->sortBy('band')->take(8)->mapWithKeys(fn ($r) => [
                    ($r->band * 600).'-'.(($r->band + 1) * 600).'px' => round($r->hits / $total, 3),
                ]);
            })->all();
    }
}

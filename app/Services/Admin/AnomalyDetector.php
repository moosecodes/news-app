<?php

namespace App\Services\Admin;

use Illuminate\Support\Carbon;

/**
 * Rule-based checks over the metrics and the system snapshot. The rules decide
 * what is unusual; the AI insights only explain and prioritize what they find.
 */
class AnomalyDetector
{
    /**
     * @param  array  $metrics  Metrics::overview() over at least 15 days
     * @param  array  $system  SystemStatus::snapshot()
     * @return array<int, array{key: string, severity: string, title: string, detail: string}>
     */
    public function detect(array $metrics, array $system): array
    {
        $found = [];
        $add = function (string $key, string $severity, string $title, string $detail) use (&$found) {
            $found[] = compact('key', 'severity', 'title', 'detail');
        };

        $this->traffic($metrics['daily'] ?? [], $add);

        foreach ($system['pipeline']['sources'] ?? [] as $source) {
            $hours = $source['latest'] ? Carbon::parse($source['latest'])->diffInHours(now()) : null;
            if ($hours !== null && $hours >= 12) {
                $add("stale:{$source['source']}", $hours >= 36 ? 'critical' : 'warning',
                    "No new {$source['source']} articles for {$hours} hours",
                    'news:fetch runs every 3 hours, so this source has failed several runs in a row. Check its API key, quota or feed URL.');
            }
        }

        $ml = $system['services']['ml'] ?? [];
        if (($ml['enabled'] ?? false) && ($ml['ok'] ?? null) === false) {
            $add('ml-down', 'critical', 'The ML service is not answering',
                'Embeddings, story grouping, topics and semantic search are paused; search falls back to keywords.');
        } elseif (($system['pipeline']['awaiting_embedding'] ?? 0) > 0) {
            $add('embedding-backlog', 'warning', "{$system['pipeline']['awaiting_embedding']} articles have waited over 30 minutes for embeddings",
                'news:enrich runs every 5 minutes; a backlog means it is failing or too slow.');
        }

        if (($failed = $system['queue']['failed_24h'] ?? 0) > 0) {
            $add('failed-jobs', 'warning', "{$failed} queued jobs failed in the last 24 hours", 'See the last failure under Queue.');
        }

        $errors = $system['logs']['errors_24h'] ?? 0;
        if ($errors > 0) {
            $add('log-errors', $errors >= 50 ? 'critical' : 'warning', "{$errors} errors logged in the last 24 hours",
                'The newest are listed under Logs.');
        }

        $disk = $system['server']['disk_used_share'] ?? null;
        if ($disk !== null && $disk >= 0.8) {
            $add('disk', $disk >= 0.9 ? 'critical' : 'warning', sprintf('Disk is %d%% full', $disk * 100),
                'Old Docker images and logs are the usual culprits.');
        }

        if (($system['app']['debug'] ?? false) && ($system['app']['environment'] ?? '') === 'production') {
            $add('debug', 'critical', 'APP_DEBUG is on in production', 'Error pages show stack traces and settings to visitors. Set APP_DEBUG=false.');
        }

        $pipeline = $system['pipeline'] ?? [];
        if (($pipeline['summaries_cap'] ?? 0) > 0 && ($pipeline['summaries_today'] ?? 0) >= $pipeline['summaries_cap']) {
            $add('summary-cap', 'info', 'Daily AI summary cap reached',
                "{$pipeline['summaries_today']} of {$pipeline['summaries_cap']} summaries written today; more wait until tomorrow (OPENAI_DAILY_SUMMARIES).");
        }

        $totals = $metrics['totals'] ?? [];
        $choices = ($totals['consent_granted'] ?? 0) + ($totals['consent_denied'] ?? 0);
        if ($choices >= 20 && ($totals['consent_rate'] ?? 1) < 0.2) {
            $add('low-consent', 'info', sprintf('Only %d%% of visitors accept mouse tracking', $totals['consent_rate'] * 100),
                'Heatmaps come from a small, possibly unrepresentative group.');
        }

        $search = $metrics['search'] ?? [];
        if (($search['searches'] ?? 0) >= 20 && $search['no_results'] / $search['searches'] > 0.3) {
            $add('search-empty', 'info', sprintf('%d%% of searches find nothing', 100 * $search['no_results'] / $search['searches']),
                'Visitors look for things the site does not carry; the top queries show what.');
        }

        $order = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($found, fn ($a, $b) => $order[$a['severity']] <=> $order[$b['severity']]);

        return $found;
    }

    /** Yesterday, and today so far scaled to a full day, against the 14 days before. */
    private function traffic(array $daily, callable $add): void
    {
        if (count($daily) < 16) {
            return;
        }
        $today = array_pop($daily);
        $yesterday = array_pop($daily);
        $baseline = array_column(array_slice($daily, -14), 'views');
        $mean = array_sum($baseline) / count($baseline);
        if ($mean < 10) {
            return; // Too little traffic for a meaningful baseline.
        }
        $sd = max(sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $baseline)) / count($baseline)), sqrt($mean));

        $z = ($yesterday['views'] - $mean) / $sd;
        if ($z >= 3) {
            $add('traffic-spike', 'warning', sprintf('Yesterday had %d views, %.1f× the usual %d', $yesterday['views'], $yesterday['views'] / $mean, $mean),
                'A link from elsewhere, or automated traffic. The referrers show which.');
        } elseif ($z <= -3) {
            $add('traffic-drop', 'warning', sprintf('Yesterday had only %d views, against the usual %d', $yesterday['views'], $mean),
                'Check the site was up and the tracker loaded.');
        }

        $elapsed = (now()->getTimestamp() - now()->startOfDay()->getTimestamp()) / 86400;
        if ($elapsed >= 0.25) {
            $projected = $today['views'] / $elapsed;
            if ($projected >= $mean + 3 * $sd && $projected >= 2 * $mean) {
                $add('traffic-spike-today', 'warning', sprintf('Today is on course for about %d views, %.1f× usual', $projected, $projected / $mean),
                    'A link from elsewhere, or automated traffic. The referrers show which.');
            }
        }
    }
}

<?php

namespace App\Services\Analytics;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Turns one batch from the browser tracker (resources/js/tracking/tracker.js)
 * into counter increments. Mouse positions, clicks on the page and scroll
 * depth are only kept when the visitor accepted tracking; page views and link
 * clicks are anonymous counts and are kept for everyone.
 */
class Recorder
{
    public const DEVICES = ['mobile', 'tablet', 'desktop'];

    public function record(array $batch, Request $request): void
    {
        if (! $this->accepts($request)) {
            return;
        }

        $path = self::normalizePath((string) ($batch['path'] ?? ''));
        if ($path === null) {
            return;
        }
        $device = in_array($batch['device'] ?? null, self::DEVICES, true) ? $batch['device'] : 'desktop';
        $consent = ($batch['consent'] ?? false) === true;
        $day = now()->toDateString();

        DB::transaction(function () use ($batch, $request, $path, $device, $consent, $day) {
            if (in_array($batch['consent_choice'] ?? null, ['granted', 'denied'], true)) {
                Counters::add('analytics_consents', [
                    ['day' => $day, 'choice' => $batch['consent_choice'], 'hits' => 1],
                ], ['day', 'choice'], ['hits']);
            }

            $trackedView = $consent && ($batch['tracked_view'] ?? false) === true;
            if (($batch['view'] ?? false) === true) {
                $this->recordView($request, $batch, $path, $device, $trackedView, $day);
            } elseif ($trackedView) {
                // The visitor allowed tracking after the view was counted.
                Counters::add('analytics_page_views', [[
                    'day' => $day, 'path' => $path, 'device' => $device, 'referrer' => '', 'views' => 0, 'tracked_views' => 1,
                ]], ['day', 'path', 'device', 'referrer'], ['views', 'tracked_views']);
            }

            $this->recordLinks($batch['links'] ?? [], $path, $day, $request);

            if (! $consent) {
                return;
            }

            $cells = [];
            foreach ($this->cells($batch['moves'] ?? [], config('analytics.max_cells'), true) as [$x, $y, $n]) {
                $key = "move:$x:$y";
                $cells[$key] = ['day' => $day, 'path' => $path, 'device' => $device, 'kind' => 'move', 'x' => $x, 'y' => $y,
                    'hits' => ($cells[$key]['hits'] ?? 0) + $n];
            }
            foreach ($this->cells($batch['clicks'] ?? [], config('analytics.max_clicks'), false) as [$x, $y]) {
                $key = "click:$x:$y";
                $cells[$key] = ['day' => $day, 'path' => $path, 'device' => $device, 'kind' => 'click', 'x' => $x, 'y' => $y,
                    'hits' => ($cells[$key]['hits'] ?? 0) + 1];
            }
            Counters::add('analytics_heatmap_cells', array_values($cells), ['day', 'path', 'device', 'kind', 'x', 'y'], ['hits']);

            $scroll = $batch['scroll'] ?? null;
            if (is_int($scroll) && $scroll >= 0 && $scroll <= 100) {
                Counters::add('analytics_scroll_depths', [
                    ['day' => $day, 'path' => $path, 'device' => $device, 'bucket' => intdiv($scroll, 10), 'hits' => 1],
                ], ['day', 'path', 'device', 'bucket'], ['hits']);
            }
        });
    }

    /** Collapses ids and tokens so /reset-password/<token> is one page, not thousands. */
    public static function normalizePath(string $path): ?string
    {
        $path = strtok($path, '?#') ?: '';
        if (! str_starts_with($path, '/') || str_starts_with($path, '/admin') || str_starts_with($path, '/api/')) {
            return null;
        }

        $segments = array_map(function ($segment) {
            if (preg_match('/^\d+$/', $segment)) {
                return '{id}';
            }

            return preg_match('/^[A-Za-z0-9_\-.]{20,}$/', $segment) ? '{token}' : $segment;
        }, explode('/', $path));

        $path = mb_substr(implode('/', $segments), 0, 191);

        return preg_match('#^/[A-Za-z0-9/_\-.{}]*$#', $path) ? $path : null;
    }

    /** Do Not Track, Global Privacy Control and crawlers are never counted. */
    private function accepts(Request $request): bool
    {
        return config('analytics.enabled')
            && $request->header('DNT') !== '1'
            && $request->header('Sec-GPC') !== '1'
            && ! preg_match(config('analytics.bot_pattern'), (string) $request->userAgent());
    }

    private function recordView(Request $request, array $batch, string $path, string $device, bool $tracked, string $day): void
    {
        $referrer = '';
        $host = parse_url((string) ($batch['referrer'] ?? ''), PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, $request->getHost()) !== 0) {
            $referrer = mb_substr(strtolower(preg_replace('/^www\./i', '', $host)), 0, 100);
        }

        Counters::add('analytics_page_views', [[
            'day' => $day, 'path' => $path, 'device' => $device, 'referrer' => $referrer,
            'views' => 1, 'tracked_views' => $tracked ? 1 : 0,
        ]], ['day', 'path', 'device', 'referrer'], ['views', 'tracked_views']);

        // The salt includes the day: the hash says "a distinct visitor today",
        // and can't be matched with the same visitor's hash from another day.
        $hash = hash('sha256', implode('|', [config('app.key'), $day, $request->ip(), (string) $request->userAgent()]));
        DB::table('analytics_visitors')->insertOrIgnore(['day' => $day, 'hash' => $hash]);
    }

    private function recordLinks(mixed $links, string $path, string $day, Request $request): void
    {
        if (! is_array($links)) {
            return;
        }

        $rows = [];
        foreach (array_slice($links, 0, config('analytics.max_links')) as $link) {
            $href = is_array($link) ? $this->normalizeHref($link['href'] ?? null, $request) : null;
            if ($href === null) {
                continue;
            }
            $hash = sha1($href);
            $label = is_string($link['label'] ?? null) ? mb_substr(trim(preg_replace('/\s+/', ' ', $link['label'])), 0, 120) : '';
            $articleId = is_int($link['article_id'] ?? null) && $link['article_id'] > 0 ? $link['article_id'] : null;

            $rows[$hash] = [
                'day' => $day, 'path' => $path, 'href_hash' => $hash, 'href' => $href,
                'label' => $label ?: ($rows[$hash]['label'] ?? ''),
                'news_article_id' => $articleId,
                'clicks' => ($rows[$hash]['clicks'] ?? 0) + 1,
            ];
        }

        // The label and article are kept from the first click of the day.
        Counters::add('analytics_link_clicks', array_values($rows), ['day', 'path', 'href_hash'], ['clicks']);
    }

    /** Internal links keep only their path; external links lose the #fragment. */
    private function normalizeHref(mixed $href, Request $request): ?string
    {
        if (! is_string($href) || $href === '' || strlen($href) > 2000) {
            return null;
        }
        if (str_starts_with($href, 'event:')) {
            return preg_match('/^event:[a-z0-9_\-.]{1,60}$/i', $href) ? $href : null;
        }

        $parts = parse_url($href);
        if (! isset($parts['scheme'], $parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
            return null;
        }
        if (strcasecmp($parts['host'], $request->getHost()) === 0) {
            return self::normalizePath($parts['path'] ?? '/');
        }

        return mb_substr(strtok($href, '#'), 0, 500);
    }

    /** Keeps well-formed [x, y(, n)] rows inside the grid. */
    private function cells(mixed $rows, int $limit, bool $withCount): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $cells = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            if (! is_array($row) || count($row) !== ($withCount ? 3 : 2) || ! array_is_list($row)) {
                continue;
            }
            [$x, $y] = $row;
            $n = $withCount ? $row[2] : 1;
            if (! is_int($x) || ! is_int($y) || ! is_int($n) || $x < 0 || $x > 99 || $y < 0
                || $y > config('analytics.max_row') || $n < 1 || $n > 1000) {
                continue;
            }
            $cells[] = $withCount ? [$x, $y, $n] : [$x, $y];
        }

        return $cells;
    }
}

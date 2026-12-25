<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Is the news fetch working? Checked hourly from outside the server by
 * .github/workflows/news-health.yml, so it still alerts when the scheduler
 * itself is down. Public: it only reveals how old each source's newest article is.
 */
class NewsHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $report = Cache::remember('news-health', 60, function () {
            $limit = (int) config('news.health.stale_hours');
            $newest = DB::table('news_articles')
                ->groupBy('api_source')
                ->selectRaw('api_source, max(created_at) as newest')
                ->pluck('newest', 'api_source');

            $sources = collect(self::expectedSources())->map(function (string $source) use ($newest, $limit) {
                $at = $newest[$source] ?? null;
                $hours = $at ? round(Carbon::parse($at)->floatDiffInHours(now()), 1) : null;

                return [
                    'source' => $source,
                    'newest_article_at' => $at ? Carbon::parse($at)->toIso8601String() : null,
                    'hours_ago' => $hours,
                    'ok' => $hours !== null && $hours < $limit,
                ];
            })->values();

            return [
                'status' => $sources->every('ok') ? 'ok' : 'stale',
                'stale_after_hours' => $limit,
                'checked_at' => now()->toIso8601String(),
                'sources' => $sources,
            ];
        });

        // 200 either way: the status field says whether fetching works.
        return response()->json($report)->header('Cache-Control', 'no-store');
    }

    /** The sources news:fetch pulls from (see NewsFetcher::fetch). */
    public static function expectedSources(): array
    {
        return array_values(array_filter([
            'newsapi.org',
            'newsdata.io',
            config('news.rss.enabled') ? 'rss' : null,
        ]));
    }
}

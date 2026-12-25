<?php

namespace App\Http\Controllers;

use App\Services\Admin\AnomalyDetector;
use App\Services\Admin\InsightWriter;
use App\Services\Admin\SystemStatus;
use App\Services\Analytics\Metrics;
use App\Services\Analytics\Recorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AdminController extends Controller
{
    public function __construct(
        private Metrics $metrics,
        private SystemStatus $system,
        private AnomalyDetector $anomalies,
    ) {
    }

    public function overview(Request $request): Response
    {
        $days = $this->days($request);
        $system = $this->system->snapshot();

        return Inertia::render('Admin/Overview', [
            'days' => $days,
            'ranges' => Metrics::RANGES,
            'metrics' => $this->metrics->overview($days),
            'anomalies' => $this->anomalies->detect($this->metrics->overview(30), $system),
        ]);
    }

    public function heatmap(Request $request): Response
    {
        return Inertia::render('Admin/Heatmap', [
            'paths' => $this->metrics->heatmapPaths(),
            'devices' => Recorder::DEVICES,
            'ranges' => Metrics::RANGES,
            'rowPx' => config('analytics.row_px'),
            'sampleMs' => config('analytics.move_sample_ms'),
        ]);
    }

    public function heatmapCells(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:191'],
            'device' => ['required', Rule::in(Recorder::DEVICES)],
            'kind' => ['required', Rule::in(['move', 'click'])],
            'days' => ['required', 'integer', Rule::in(Metrics::RANGES)],
        ]);

        return response()->json($this->metrics->heatmap($data['path'], $data['device'], $data['kind'], (int) $data['days']));
    }

    public function system(): Response
    {
        $system = $this->system->snapshot();

        return Inertia::render('Admin/System', [
            'system' => $system,
            'anomalies' => $this->anomalies->detect($this->metrics->overview(30), $system),
        ]);
    }

    public function insights(InsightWriter $writer): Response
    {
        return Inertia::render('Admin/Insights', [
            'insight' => InsightWriter::latest(),
            'enabled' => $writer->enabled(),
            'ranges' => Metrics::RANGES,
            'dailyLimit' => config('analytics.insights_daily_limit'),
        ]);
    }

    public function generateInsights(Request $request, InsightWriter $writer): RedirectResponse
    {
        $days = $this->days($request);
        if (! $writer->enabled()) {
            return back()->with('flash', ['banner' => 'AI insights need OPENAI_API_KEY.', 'bannerStyle' => 'danger']);
        }
        // Each report is an OpenAI request, so there is a daily cap.
        $limit = config('analytics.insights_daily_limit');
        if (RateLimiter::tooManyAttempts('admin-insights', $limit)) {
            return back()->with('flash', ['banner' => "That's {$limit} AI reports today; the cap resets within 24 hours.", 'bannerStyle' => 'danger']);
        }
        RateLimiter::hit('admin-insights', 86400);

        $system = $this->system->snapshot();
        try {
            $writer->write($days, $system, $this->anomalies->detect($this->metrics->overview(30), $system));
        } catch (Throwable $e) {
            report($e);

            return back()->with('flash', ['banner' => 'The AI report failed: '.mb_substr($e->getMessage(), 0, 120), 'bannerStyle' => 'danger']);
        }

        return redirect()->route('admin.insights');
    }

    private function days(Request $request): int
    {
        $days = (int) $request->input('days', 30);

        return in_array($days, Metrics::RANGES, true) ? $days : 30;
    }
}

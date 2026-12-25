<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\NewsHealthController;
use App\Http\Controllers\SaveArticleController;
use App\Models\Briefing;
use App\Models\NewsArticle;
use App\Services\Recommender;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function (Request $request, Recommender $recommender) {
    $newest = NewsArticle::homepageMix(10);
    $trending = NewsArticle::trending(3);
    $forYou = $request->user() ? $recommender->forUser($request->user())
        ->reject(fn (NewsArticle $a) => $newest->contains('id', $a->id))
        ->values() : [];

    return Inertia::render('HomePage', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'newest' => $newest,
        'trending' => $trending,
        'briefing' => Briefing::forHomepage(),
        'forYou' => $forYou,
    ]);
});

// Whether the news fetch is working; checked hourly by .github/workflows/news-health.yml.
Route::get('/health/news', NewsHealthController::class)->middleware('throttle:api')->name('health.news');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function (Request $request) {
        return Inertia::render('Dashboard', [
            'savedArticles' => $request->user()->savedArticles()->limit(100)->get(),
        ]);
    })->name('dashboard');

    // Saving needs the session (web middleware), so these live here, not in api.php.
    Route::middleware('throttle:article-actions')->group(function () {
        Route::post('/articles/{article}/save', [SaveArticleController::class, 'save'])->name('articles.save');
        Route::delete('/articles/{article}/save', [SaveArticleController::class, 'unsave'])->name('articles.unsave');
    });
});

// Analytics and system status. Everyone not in ADMIN_EMAILS gets a 404.
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'admin',
])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'overview'])->name('overview');
    Route::get('/heatmap', [AdminController::class, 'heatmap'])->name('heatmap');
    Route::get('/heatmap/cells', [AdminController::class, 'heatmapCells'])->name('heatmap.cells');
    Route::get('/system', [AdminController::class, 'system'])->name('system');
    Route::get('/insights', [AdminController::class, 'insights'])->name('insights');
    Route::post('/insights', [AdminController::class, 'generateInsights'])->name('insights.generate');
});

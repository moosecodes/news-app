<?php

use App\Http\Controllers\SaveArticleController;
use App\Models\NewsArticle;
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

Route::get('/', function () {
    $newest = NewsArticle::homepageMix(10);

    $trending = NewsArticle::query()->orderBy('favs', 'DESC')
        ->limit(3)
        ->get();

    return Inertia::render('HomePage', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'newest' => $newest,
        'trending' => $trending,
    ]);
});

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

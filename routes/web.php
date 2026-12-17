<?php

use App\Models\NewsArticle;
use Illuminate\Foundation\Application;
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
    // Newest stories from every source, by publish time (ISO 8601 strings sort
    // chronologically); id breaks ties and orders articles without a date.
    $newest = NewsArticle::query()
        ->orderByDesc('publishedAt')
        ->orderByDesc('id')
        ->limit(10)
        ->get();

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
    Route::get('/dashboard', function () {
        return Inertia::render('Dashboard');
    })->name('dashboard');
});

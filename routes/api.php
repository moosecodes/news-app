<?php

use App\Http\Controllers\LikeArticleController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\SearchNewsController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\ViewedArticleController;
use App\Http\Controllers\WeatherController;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::middleware([
    'weather',
])->group(function () {
    Route::get('/weather/all', [WeatherController::class, 'show']);
    Route::get('/weather/{zip}', [WeatherController::class, 'create']);
});

Route::middleware('throttle:news-fetch')->group(function () {
    Route::get('/news/fetch', [NewsController::class, 'fetch']);
});

Route::middleware('throttle:article-actions')->group(function () {
    Route::put('/like', [LikeArticleController::class, 'like']);

    Route::post('/viewed', [ViewedArticleController::class, 'viewed']);
    Route::post('/search', [SearchNewsController::class, 'search']);
    Route::post('/search/{search}/click', [SearchNewsController::class, 'click']);
});

// Analytics batches from the browser tracker: their own, higher limit instead of
// the shared api one (a page sends one every 10 seconds while it is open).
Route::post('/t', [TrackController::class, 'store'])
    ->withoutMiddleware(ThrottleRequests::class.':api')
    ->middleware('throttle:tracking');

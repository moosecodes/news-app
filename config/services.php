<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'newsapi' => [
        'url' => env('NEWSAPI_ORG_URL', 'https://newsapi.org/v2/top-headlines'),
        'key' => env('NEWSAPI_ORG_KEY'),
    ],

    // Python ML service (ml/), reachable on the Docker network. Empty disables it.
    'ml' => [
        'url' => env('ML_URL', 'http://ml:8000'),
        'timeout' => (int) env('ML_TIMEOUT', 30),
        // Search waits for the query embedding; fall back to keywords quickly.
        'search_timeout' => (int) env('ML_SEARCH_TIMEOUT', 3),
        // Chosen in ml/reports/stories.md and ml/reports/search.md.
        'story_threshold' => 0.77,
        'story_window_hours' => 72,
        'search_min_score' => 0.6,
        'search_keyword_weight' => 0.1,
        // Predicted categories below this confidence are not stored.
        'category_min_confidence' => 0.5,
    ],

    // Claude API, for story summaries and the briefing. Empty key disables them.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        'effort' => env('ANTHROPIC_EFFORT', 'low'),
        // Cost guard: at most this many story summaries per day.
        'daily_summaries' => (int) env('ANTHROPIC_DAILY_SUMMARIES', 40),
    ],

    'newsdata' => [
        'url' => env('NEWSDATA_API_URL', 'https://newsdata.io/api/1/news'),
        'key' => env('NEWSDATA_API_KEY'),
    ],

];

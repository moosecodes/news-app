<?php

return [

    // Turn off to drop every tracking request (the endpoint still answers 204).
    'enabled' => (bool) env('ANALYTICS_ENABLED', true),

    // Counters older than this are deleted daily by analytics:prune.
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),

    // The tracker samples the mouse position this often (ms). Each heatmap
    // "move" hit is therefore this much time with the mouse in that cell.
    'move_sample_ms' => 250,

    // Grid: x is the share of the content column (100 columns), y is 10 px rows.
    'row_px' => 10,
    'max_row' => 5000,

    // Per request, anything beyond these is dropped.
    'max_cells' => 1500,
    'max_clicks' => 200,
    'max_links' => 50,

    // Requests from crawlers are not counted.
    'bot_pattern' => '/bot|crawl|spider|slurp|preview|headless|lighthouse|python-requests|curl|wget|monitor/i',

    // Accounts allowed into /admin, comma-separated (set in news.env).
    'admin_emails' => array_values(array_filter(array_map(
        fn ($e) => strtolower(trim($e)),
        explode(',', (string) env('ADMIN_EMAILS', ''))
    ))),

    // AI insights the admin screen may request per day (OpenAI API).
    'insights_daily_limit' => (int) env('ADMIN_INSIGHTS_DAILY', 10),

];

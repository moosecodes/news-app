<?php

/*
| News sources and the topic labels used for machine learning.
|
| Every article gets at most one category from the list below. Sources that
| label their articles (newsdata.io categories, section RSS feeds) provide the
| training data for the topic classifier; the classifier labels the rest.
*/

return [

    'categories' => [
        'business',
        'technology',
        'science',
        'health',
        'sports',
        'entertainment',
        'politics',
        'world',
    ],

    // newsdata.io allows five categories per request on the free plan, so the
    // fetch rotates through these sets to collect labels for every topic.
    'newsdata_category_sets' => [
        'top,business,technology,sports,health',
        'science,entertainment,politics,world,environment',
    ],

    // newsdata.io category => our category. Unlisted ones ("top", "domestic",
    // "other"...) say nothing about the topic and are not stored.
    'newsdata_category_map' => [
        'business' => 'business',
        'technology' => 'technology',
        'science' => 'science',
        'environment' => 'science',
        'health' => 'health',
        'sports' => 'sports',
        'entertainment' => 'entertainment',
        'politics' => 'politics',
        'world' => 'world',
    ],

    // Section feeds: each feed's articles are labeled with its category.
    'rss' => [
        'enabled' => env('NEWS_RSS_ENABLED', true),
        'feeds' => [
            ['source' => 'BBC News', 'category' => 'business', 'url' => 'https://feeds.bbci.co.uk/news/business/rss.xml'],
            ['source' => 'BBC News', 'category' => 'technology', 'url' => 'https://feeds.bbci.co.uk/news/technology/rss.xml'],
            ['source' => 'BBC News', 'category' => 'science', 'url' => 'https://feeds.bbci.co.uk/news/science_and_environment/rss.xml'],
            ['source' => 'BBC News', 'category' => 'health', 'url' => 'https://feeds.bbci.co.uk/news/health/rss.xml'],
            ['source' => 'BBC News', 'category' => 'entertainment', 'url' => 'https://feeds.bbci.co.uk/news/entertainment_and_arts/rss.xml'],
            ['source' => 'BBC News', 'category' => 'politics', 'url' => 'https://feeds.bbci.co.uk/news/politics/rss.xml'],
            ['source' => 'BBC News', 'category' => 'world', 'url' => 'https://feeds.bbci.co.uk/news/world/rss.xml'],
            ['source' => 'BBC Sport', 'category' => 'sports', 'url' => 'https://feeds.bbci.co.uk/sport/rss.xml'],
            ['source' => 'NPR', 'category' => 'business', 'url' => 'https://feeds.npr.org/1006/rss.xml'],
            ['source' => 'NPR', 'category' => 'technology', 'url' => 'https://feeds.npr.org/1019/rss.xml'],
            ['source' => 'NPR', 'category' => 'science', 'url' => 'https://feeds.npr.org/1007/rss.xml'],
            ['source' => 'NPR', 'category' => 'health', 'url' => 'https://feeds.npr.org/1128/rss.xml'],
            ['source' => 'NPR', 'category' => 'politics', 'url' => 'https://feeds.npr.org/1014/rss.xml'],
            ['source' => 'NPR', 'category' => 'world', 'url' => 'https://feeds.npr.org/1004/rss.xml'],
            ['source' => 'NPR', 'category' => 'entertainment', 'url' => 'https://feeds.npr.org/1008/rss.xml'],
            ['source' => 'NPR', 'category' => 'sports', 'url' => 'https://feeds.npr.org/1055/rss.xml'],
        ],
    ],

];

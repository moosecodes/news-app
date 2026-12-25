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
        // Specialist topics, labeled by dedicated outlets' feeds below. An
        // article gets one label, so AI news is "ai" rather than "technology".
        'crypto',
        'ai',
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
            ['source' => 'Ars Technica', 'category' => 'ai', 'url' => 'https://arstechnica.com/ai/feed/'],
            ['source' => 'TechCrunch', 'category' => 'ai', 'url' => 'https://techcrunch.com/category/artificial-intelligence/feed/'],
            ['source' => 'MIT Technology Review', 'category' => 'ai', 'url' => 'https://www.technologyreview.com/topic/artificial-intelligence/feed'],
            ['source' => 'Decrypt', 'category' => 'crypto', 'url' => 'https://decrypt.co/feed'],
            ['source' => 'Cointelegraph', 'category' => 'crypto', 'url' => 'https://cointelegraph.com/rss'],
            ['source' => 'The Block', 'category' => 'crypto', 'url' => 'https://www.theblock.co/rss.xml'],
        ],
    ],

    // /health/news (checked hourly by .github/workflows/news-health.yml) says
    // "stale" when a source has had no new article for this long. news:fetch
    // runs every 3 hours, so 12 hours means about four failed runs in a row.
    'health' => [
        'stale_hours' => (int) env('NEWS_STALE_HOURS', 12),
    ],

];

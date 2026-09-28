<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Bot / crawler user-agent fragments
    |--------------------------------------------------------------------------
    | Requests whose User-Agent contains any of these fragments (case-insensitive)
    | are never tracked as visitors or visits. Empty user-agents are treated as bots.
    */
    'bot_user_agents' => [
        // search & social crawlers
        'Googlebot', 'Bingbot', 'Slurp', 'DuckDuckBot', 'Baiduspider', 'YandexBot', 'facebot',
        'facebookexternalhit', 'ia_archiver', 'WhatsApp', 'TelegramBot', 'Twitterbot', 'LinkedInBot',
        'Pinterestbot', 'Slackbot', 'Discordbot', 'Google-Structured-Data-Testing-Tool', 'CriteoBot',
        'Applebot', 'HeadlessChrome', 'UptimeRobot',
        // generic markers
        'bot', 'spider', 'crawler', 'crawling', 'scraper', 'HealthCheck', 'monitor',
        // http clients / scanners
        'curl/', 'wget', 'python', 'Go-http-client', 'Java/', 'libwww', 'okhttp', 'axios/',
        'node-fetch', 'Scrapy', 'HttpClient', 'PostmanRuntime', 'Nmap', 'masscan', 'zgrab',
    ],

    /*
    |--------------------------------------------------------------------------
    | Anonymous visitor retention
    |--------------------------------------------------------------------------
    | Visitors who declined consent get a per-day hashed identity. The row is
    | deleted after this many days (their visits stay, detached from any visitor).
    */
    'anonymous_visitor_days' => 15,

    /*
    |--------------------------------------------------------------------------
    | Interaction targets accepted by POST /tracking/hit
    |--------------------------------------------------------------------------
    */
    'interactable_models' => [
        'Product' => \App\Models\Product::class,
        'Category' => \App\Models\Category::class,
        'Campaign' => \App\Models\Campaign::class,
        'Poster' => \App\Models\Poster::class,
    ],

    'interaction_types' => [
        'view', 'click', 'heartbeat',
        'product_view', 'filter', 'drawer_open', 'campaign_impression', 'tab',
        'poster_view', 'poster_slide', 'poster_close',
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed `meta` keys per interaction type
    |--------------------------------------------------------------------------
    | POST /tracking/hit accepts a `meta` object only for types listed here;
    | any key not in the type's whitelist is stripped before saving. Types not
    | listed here may not send `meta` at all (kept null).
    */
    'interaction_meta' => [
        'product_view' => ['seconds', 'from'],
        'filter' => ['vegan', 'vegetarian', 'glutenFree'],
        'drawer_open' => ['tab', 'source'],
        'tab' => ['tab'],
        'poster_view' => ['type', 'slides'],
        'poster_slide' => ['index'],
        'poster_close' => ['at', 'via'],
    ],

    // Seconds of inactivity after which a new visit (session) is opened.
    'session_minutes' => 30,

    // Upper bound for a single heartbeat's duration payload (client sends 10).
    'max_hit_duration' => 60,
];

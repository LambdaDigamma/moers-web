<?php

$festivalNewsFeedId = env('FESTIVAL_NEWS_FEED_ID');

return [
    'current_collection' => env('FESTIVAL_CURRENT_COLLECTION', 'moers-festival-'.date('Y')),

    'feed_aliases' => [
        3 => (int) env('FESTIVAL_NEWS_FEED_ID', 3),
    ],

    'news' => [
        'source_feed_id' => is_numeric($festivalNewsFeedId) ? (int) $festivalNewsFeedId : null,
        'page_slug_sections' => ['n', 'news', 'neuigkeiten'],

        /*
         * Seconds the composed feed of the news tab is kept in the cache.
         */
        'cache_seconds' => (int) env('FESTIVAL_NEWS_CACHE_SECONDS', 60),

        /*
         * The sections of the news tab, top to bottom. Each one shows the posts of the feed
         * with the given identifier and is left out while that feed has no posts to show.
         *
         * layout: hero, videos, list or grid.
         * order: "newest" (default) or "manual" (publications.order first, then newest).
         * title: the feed name unless given here, as a string or per locale; null shows no title.
         */
        'sections' => [
            [
                'id' => 'featured',
                'feed' => 'moers-festival-featured',
                'layout' => 'hero',
                'order' => 'manual',
                'limit' => 6,
                'title' => null,
            ],
            [
                'id' => 'recaps',
                'feed' => 'moers-festival-recaps',
                'layout' => 'videos',
                'limit' => 12,
            ],
            [
                'id' => 'latest',
                'feed' => 'moers-festival-news',
                'layout' => 'list',
                'limit' => 20,
                'title' => ['de' => 'Neuigkeiten', 'en' => 'News'],
            ],
            [
                'id' => 'instagram',
                'feed' => 'moers-festival-instagram',
                'layout' => 'grid',
                'limit' => 18,
                'link' => [
                    'title' => '@moersfestival',
                    'url' => 'https://www.instagram.com/moersfestival/',
                ],
            ],
        ],
    ],

    'pagination' => [
        'events' => 400,
        'content' => 200,
        'feed_posts' => 10,
        'max_page_size' => 100,
    ],

    'stream' => [
        'url' => env('FESTIVAL_STREAM_URL'),
        'start_date' => env('FESTIVAL_STREAM_START_DATE'),
        'failure_title' => env('FESTIVAL_STREAM_FAILURE_TITLE', 'Kein aktiver Livestream'),
        'failure_description' => env(
            'FESTIVAL_STREAM_FAILURE_DESCRIPTION',
            'Momentan läuft kein Livestream. Komme bald wieder, um Dir den Livestream anzusehen.'
        ),
    ],

    'ios_app_update' => [
        'force_update' => env('FESTIVAL_IOS_FORCE_UPDATE', false),
        'enable_closing' => env('FESTIVAL_IOS_FORCE_UPDATE_ENABLE_CLOSING', false),
    ],
];

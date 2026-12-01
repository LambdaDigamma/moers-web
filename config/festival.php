<?php

use Modules\Festival\FestivalFeed;
use Modules\Festival\News\NewsSectionLayout;

return [
    'current_collection' => env('FESTIVAL_CURRENT_COLLECTION', 'moers-festival-'.date('Y')),

    'news' => [
        /*
         * A feed whose posts get a festival page slug although it is none of the festival
         * feeds (FestivalFeed). Older deployments set it to the news feed's id.
         */
        'source_feed_id' => is_numeric(env('FESTIVAL_NEWS_FEED_ID')) ? (int) env('FESTIVAL_NEWS_FEED_ID') : null,

        /*
         * Slug sections of festival pages that older app versions list as news (/api/v1).
         */
        'page_slug_sections' => ['n', 'news', 'neuigkeiten'],

        /*
         * Seconds the composed news tab is kept in the cache.
         */
        'cache_seconds' => (int) env('FESTIVAL_NEWS_CACHE_SECONDS', 60),

        /*
         * The sections of the news tab, top to bottom. Each shows up to `limit` posts of its
         * feed, newest first; `manual_order` puts the feed's manual order (publications.order)
         * first. `title` is the feed name unless given here, as a string or per locale; null
         * shows no title.
         */
        'sections' => [
            [
                'id' => 'featured',
                'feed' => FestivalFeed::Featured,
                'layout' => NewsSectionLayout::Hero,
                'manual_order' => true,
                'limit' => 6,
                'title' => null,
            ],
            [
                'id' => 'recaps',
                'feed' => FestivalFeed::Recaps,
                'layout' => NewsSectionLayout::Videos,
                'limit' => 12,
            ],
            [
                'id' => 'latest',
                'feed' => FestivalFeed::News,
                'layout' => NewsSectionLayout::List,
                'limit' => 20,
                'title' => ['de' => 'Neuigkeiten', 'en' => 'News'],
            ],
            [
                'id' => 'instagram',
                'feed' => FestivalFeed::Instagram,
                'layout' => NewsSectionLayout::Grid,
                'limit' => 18,
                'link' => [
                    'title' => '@moersfestival',
                    'url' => 'https://www.instagram.com/moersfestival/',
                ],
            ],
        ],
    ],

    /*
     * The layers of the festival ground map, drawn bottom to top. Each is a GeoJSON file in
     * public/fgd.
     */
    'map_layers' => ['surfaces', 'dorf', 'camping', 'stages', 'tickets', 'toilets', 'medical_service', 'transportation'],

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

    /*
     * Whether app versions must update before they can be used, per platform.
     */
    'app_update' => [
        'ios' => [
            'force_update' => (bool) env('FESTIVAL_IOS_FORCE_UPDATE', false),
            'enable_closing' => (bool) env('FESTIVAL_IOS_FORCE_UPDATE_ENABLE_CLOSING', false),
        ],
        'android' => [
            'force_update' => (bool) env('FESTIVAL_ANDROID_FORCE_UPDATE', false),
            'enable_closing' => (bool) env('FESTIVAL_ANDROID_FORCE_UPDATE_ENABLE_CLOSING', false),
        ],
    ],
];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Definition files
    |--------------------------------------------------------------------------
    |
    | Where the YAML files live that define sites, blueprints, fieldsets and the collection,
    | global set and asset container configs (`content/collections`, `content/globals`,
    | `content/assets`).
    |
    */

    'paths' => [
        'sites' => resource_path('sites.yaml'),
        'blueprints' => resource_path('blueprints'),
        'fieldsets' => resource_path('fieldsets'),
        'content' => base_path('content'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Image presets
    |--------------------------------------------------------------------------
    |
    | Sizes of the images made from uploaded assets: `w` and `h` in pixels, `fit` (max, contain,
    | crop, fill) and optionally `q` (quality, 1–100). Asset containers name the presets they warm
    | on upload. `phone` matches the phone conversion of the media library.
    |
    */

    'presets' => [
        'phone' => ['w' => 1200, 'h' => 2400, 'fit' => 'max'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    |
    | The largest image an asset container accepts, in kilobytes.
    |
    */

    'max_upload_kilobytes' => 10240,
];

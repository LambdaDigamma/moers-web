<?php

return [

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

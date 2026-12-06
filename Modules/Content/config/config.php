<?php

return [
    'name' => 'Content',

    /*
    |--------------------------------------------------------------------------
    | Definition files
    |--------------------------------------------------------------------------
    |
    | Where the YAML files live that define sites, blueprints, fieldsets and the
    | collection and global set configs (`content/collections`, `content/globals`).
    |
    */

    'paths' => [
        'sites' => resource_path('sites.yaml'),
        'blueprints' => resource_path('blueprints'),
        'fieldsets' => resource_path('fieldsets'),
        'content' => base_path('content'),
    ],
];

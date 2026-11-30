<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Version Header
    |--------------------------------------------------------------------------
    |
    | Clients pin the shape of API responses by sending a dated version in this
    | request header. The resolved version is echoed back in the same header.
    |
    */

    'header' => 'Moers-Version',

    /*
    |--------------------------------------------------------------------------
    | Versions
    |--------------------------------------------------------------------------
    |
    | Every released version, oldest first, mapped to the version changes
    | (App\Api\VersionChange) it introduced. Controllers always build the
    | latest shape; changes downgrade it for clients pinned to older versions.
    | Requests without the header get the oldest version.
    |
    */

    'versions' => [
        '2026-12-01' => [],
    ],

];

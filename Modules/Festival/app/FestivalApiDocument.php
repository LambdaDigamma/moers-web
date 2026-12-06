<?php

namespace Modules\Festival;

use OpenApi\Attributes as OA;

/**
 * The festival app's own API document (openapi-festival.yml), from which the apps generate
 * their clients. The class itself is never used.
 */
#[OA\Info(
    version: 'set from config/api.php',
    title: 'moers festival API',
    description: <<<'MD'
        The API of the moers festival apps.

        ## Versioning

        Response shapes are pinned with a dated version in the `Moers-Version` request header,
        e.g. `Moers-Version: 2026-12-01`. Requests without the header get the oldest version.
        Every response echoes the version it was rendered for. Unknown versions are rejected
        with `400`. Clients send the version of the document they were generated from.

        A version never removes or renames a field, and never adds an enum value or block
        type; such changes come with a new version. New optional fields may appear in any
        version, so clients ignore keys they do not know.

        ## Errors

        Errors are JSON objects with a human-readable `message`.

        ## Changelog

        {changelog}
        MD,
)]
#[OA\Server(url: '/api')]
#[OA\Tag(name: 'Events', description: 'The program of the festival.')]
#[OA\Tag(name: 'Venues', description: 'Where events happen.')]
#[OA\Tag(name: 'News', description: 'Posts of the festival feeds.')]
#[OA\Tag(name: 'Pages', description: 'Screens built from blocks by the editors, such as the news tab.')]
#[OA\Tag(name: 'Map', description: 'The festival ground map.')]
#[OA\Tag(name: 'Stream', description: 'The livestream.')]
#[OA\Tag(name: 'App', description: 'App settings.')]
final class FestivalApiDocument {}

<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: '2026-12-01',
    title: 'Mein Moers API',
    description: <<<'MD'
        The public API behind the Mein Moers and moers festival apps.

        ## Versioning

        Response shapes are pinned with a dated version in the `Moers-Version` request header,
        e.g. `Moers-Version: 2026-12-01`. Requests without the header get the oldest version,
        so shipped app builds keep working. Every response echoes the version it was rendered
        for in the `Moers-Version` response header. Unknown versions are rejected with `400`.

        This document describes the latest version. Older versions differ only by the changes
        listed below.

        ## Changelog

        - `2026-12-01`: baseline.
        MD,
)]
#[OA\Server(url: '/api')]
#[OA\Tag(name: 'Festival', description: 'The moers festival app.')]
#[OA\Tag(name: 'Events', description: 'Events in Moers.')]
#[OA\Tag(name: 'News', description: 'News feeds and posts.')]
#[OA\Tag(name: 'Parking', description: 'Parking areas and their occupancy.')]
#[OA\Tag(name: 'Waste', description: 'Streets and their waste pickup dates.')]
#[OA\Tag(name: 'Multimedia', description: 'Radio broadcasts.')]
#[OA\Tag(name: 'Locations', description: 'Points of interest.')]
#[OA\Tag(name: 'Tracker', description: 'Registered tracking devices.')]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    description: 'A Sanctum personal access token.',
    scheme: 'bearer',
)]
#[OA\HeaderParameter(
    parameter: 'MoersVersion',
    name: 'Moers-Version',
    description: 'The dated API version to render the response for. Defaults to the oldest version.',
    required: false,
    schema: new OA\Schema(type: 'string', format: 'date', enum: ['2026-12-01']),
)]
#[OA\HeaderParameter(
    parameter: 'AcceptLanguage',
    name: 'Accept-Language',
    description: 'The preferred language of translated content.',
    required: false,
    schema: new OA\Schema(type: 'string', enum: ['de', 'en']),
)]
#[OA\Components(
    responses: [
        new OA\Response(
            response: 'UnknownVersion',
            description: 'The `Moers-Version` header names a version that does not exist.',
            headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion')],
            content: new OA\JsonContent(
                required: ['message', 'supported_versions'],
                properties: [
                    new OA\Property(property: 'message', type: 'string', example: 'Unknown API version [1999-01-01].'),
                    new OA\Property(property: 'supported_versions', type: 'array', items: new OA\Items(type: 'string', format: 'date')),
                ],
            ),
        ),
        new OA\Response(
            response: 'Unauthenticated',
            description: 'The request has no valid access token.',
            headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion')],
            content: new OA\JsonContent(
                required: ['message'],
                properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')],
            ),
        ),
        new OA\Response(
            response: 'NotFound',
            description: 'The resource does not exist.',
            headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion')],
        ),
    ],
    headers: [
        new OA\Header(
            header: 'MoersVersion',
            description: 'The dated API version the response was rendered for.',
            schema: new OA\Schema(type: 'string', format: 'date'),
        ),
        new OA\Header(
            header: 'ContentLanguage',
            description: 'The language of translated content.',
            schema: new OA\Schema(type: 'string', enum: ['de', 'en']),
        ),
    ],
)]
abstract class Controller extends BaseController
{
    use AuthorizesRequests;
    use DispatchesJobs;
    use ValidatesRequests;
}

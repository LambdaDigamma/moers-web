<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: 'set from config/api.php',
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

        ## Errors

        Errors are JSON objects with a human-readable `message`, whether or not the request
        asks for JSON.

        ## Changelog

        {changelog}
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
    schema: new OA\Schema(type: 'string', format: 'date'),
)]
#[OA\HeaderParameter(
    parameter: 'AcceptLanguage',
    name: 'Accept-Language',
    description: 'The preferred languages of translated content, as a standard `Accept-Language` value. Supported languages are `de` and `en`; the response says which one it used in `Content-Language`.',
    required: false,
    schema: new OA\Schema(type: 'string', example: 'de-DE,de;q=0.9,en;q=0.8'),
)]
#[OA\HeaderParameter(
    parameter: 'IfNoneMatch',
    name: 'If-None-Match',
    description: 'The `ETag` of a cached response; the server answers `304` when it is still current.',
    required: false,
    schema: new OA\Schema(type: 'string'),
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
            response: 'NotModified',
            description: 'The response matching `If-None-Match` is still current; reuse the cached copy.',
            headers: [
                new OA\Header(header: 'ETag', ref: '#/components/headers/ETag'),
                new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'),
            ],
        ),
        new OA\Response(
            response: 'NotFound',
            description: 'The resource does not exist.',
            headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion')],
            content: new OA\JsonContent(ref: '#/components/schemas/Error'),
        ),
    ],
    headers: [
        new OA\Header(
            header: 'ETag',
            description: 'Identifies this version of the response; send it back in `If-None-Match`.',
            schema: new OA\Schema(type: 'string'),
        ),
        new OA\Header(
            header: 'CacheControl',
            description: 'How long clients and shared caches may reuse the response.',
            schema: new OA\Schema(type: 'string', example: 'max-age=300, public'),
        ),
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
#[OA\Schema(
    schema: 'Error',
    required: ['message'],
    properties: [new OA\Property(property: 'message', type: 'string', example: 'Not Found')],
    type: 'object',
)]
abstract class Controller extends BaseController
{
    use AuthorizesRequests;
    use DispatchesJobs;
    use ValidatesRequests;
}

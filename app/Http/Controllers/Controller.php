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
#[OA\Response(
    response: 'Unauthenticated',
    description: 'The request has no valid access token.',
    headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion')],
    content: new OA\JsonContent(
        required: ['message'],
        properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')],
    ),
)]
abstract class Controller extends BaseController
{
    use AuthorizesRequests;
    use DispatchesJobs;
    use ValidatesRequests;
}

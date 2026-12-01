<?php

namespace App\Api\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Parameters, headers, responses and schemas every API document shares. Scanned by each
 * document in config/l5-swagger.php; the class itself is never used.
 */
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
            response: 'ValidationFailed',
            description: 'A parameter is missing or invalid.',
            headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion')],
            content: new OA\JsonContent(
                required: ['message', 'errors'],
                properties: [
                    new OA\Property(property: 'message', type: 'string'),
                    new OA\Property(property: 'errors', description: 'The messages per parameter.', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
                ],
            ),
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
final class SharedComponents {}

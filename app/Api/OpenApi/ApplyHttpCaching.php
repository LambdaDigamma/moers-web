<?php

namespace App\Api\OpenApi;

use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Context;
use OpenApi\Generator;

/**
 * Documents the HTTP caching of every operation from the `cache.headers` middleware of its
 * route, so the spec can't drift from the cache headers the API actually sends: the successful
 * response gets `Cache-Control` (and `ETag`), and ETag routes accept `If-None-Match` and may
 * answer `304 Not Modified`.
 */
class ApplyHttpCaching
{
    public function __invoke(Analysis $analysis): void
    {
        foreach ($analysis->getAnnotationsOfType(OA\Operation::class) as $operation) {
            if (! is_string($operation->operationId)) {
                continue;
            }

            $options = $this->cacheOptions(Router::getRoutes()->getByName($operation->operationId));

            if ($options !== null) {
                $this->document($analysis, $operation, $options);
            }
        }
    }

    /**
     * The options of the route's cache.headers middleware, e.g. `['public' => true,
     * 'max_age' => '300', 'etag' => true]`, or null when the route sets no cache headers.
     *
     * @return array<string, string|true>|null
     */
    public function cacheOptions(?Route $route): ?array
    {
        if ($route === null) {
            return null;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            [$name, $parameters] = array_pad(explode(':', $middleware, 2), 2, '');

            if ($name !== 'cache.headers' && $name !== SetCacheHeaders::class) {
                continue;
            }

            $options = [];

            foreach (array_filter(explode(';', $parameters)) as $option) {
                [$key, $value] = array_pad(explode('=', $option, 2), 2, true);
                $options[str_replace('-', '_', $key)] = $value;
            }

            return $options;
        }

        return null;
    }

    /**
     * @param  array<string, string|true>  $options
     */
    private function document(Analysis $analysis, OA\Operation $operation, array $options): void
    {
        $hasEtag = isset($options['etag']);

        if ($hasEtag) {
            $this->add($analysis, $operation, 'parameters', new OA\Parameter([
                'ref' => '#/components/parameters/IfNoneMatch',
                '_context' => $this->context($operation),
            ]));
        }

        foreach (Generator::isDefault($operation->responses) ? [] : $operation->responses as $response) {
            if ((string) $response->response !== '200') {
                continue;
            }

            $this->add($analysis, $response, 'headers', new OA\Header([
                'header' => 'Cache-Control',
                'ref' => '#/components/headers/CacheControl',
                '_context' => $this->context($response),
            ]));

            if ($hasEtag) {
                $this->add($analysis, $response, 'headers', new OA\Header([
                    'header' => 'ETag',
                    'ref' => '#/components/headers/ETag',
                    '_context' => $this->context($response),
                ]));
            }
        }

        if ($hasEtag) {
            $this->add($analysis, $operation, 'responses', new OA\Response([
                'response' => 304,
                'ref' => '#/components/responses/NotModified',
                '_context' => $this->context($operation),
            ]));
        }

        $operation->x = [
            ...(Generator::isDefault($operation->x) ? [] : $operation->x),
            'moers-cache' => [
                'max_age' => isset($options['max_age']) ? (int) $options['max_age'] : null,
                'public' => isset($options['public']),
                'etag' => $hasEtag,
            ],
        ];
    }

    private function add(Analysis $analysis, OA\AbstractAnnotation $parent, string $property, OA\AbstractAnnotation $annotation): void
    {
        if (Generator::isDefault($parent->{$property})) {
            $parent->{$property} = [];
        }

        $parent->{$property}[] = $annotation;
        $analysis->addAnnotation($annotation, $annotation->_context);
    }

    private function context(OA\AbstractAnnotation $parent): Context
    {
        return new Context(['generated' => true, 'nested' => $parent], $parent->_context);
    }
}

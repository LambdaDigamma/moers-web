<?php

namespace App\Api\OpenApi;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Context;
use OpenApi\Generator;

/**
 * Applies what every API route does to every operation, so the attributes only describe what
 * is particular to an endpoint:
 *
 * - the `Moers-Version` and `Accept-Language` request headers,
 * - the `Moers-Version` header on every response and `Content-Language` on successful ones,
 * - the `400` for unknown versions,
 * - no security for routes without auth middleware,
 * - responses ordered by status code.
 */
class ApplyApiConventions
{
    private const PARAMETERS = ['MoersVersion', 'AcceptLanguage'];

    public function __invoke(Analysis $analysis): void
    {
        foreach ($analysis->getAnnotationsOfType(OA\Operation::class) as $operation) {
            if (! is_string($operation->operationId)) {
                continue;
            }

            $route = Router::getRoutes()->getByName($operation->operationId);

            if ($route === null || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $this->applyParameters($analysis, $operation);
            $this->applyResponses($analysis, $operation);
            $this->applySecurity($operation, $route);
        }
    }

    private function applyParameters(Analysis $analysis, OA\Operation $operation): void
    {
        $parameters = Generator::isDefault($operation->parameters) ? [] : $operation->parameters;
        $existing = array_map(fn (OA\Parameter $parameter): mixed => $parameter->ref, $parameters);
        $conventional = [];

        foreach (self::PARAMETERS as $name) {
            $ref = "#/components/parameters/{$name}";

            if (! in_array($ref, $existing, true)) {
                $conventional[] = $this->annotate($analysis, new OA\Parameter([
                    'ref' => $ref,
                    '_context' => $this->context($operation),
                ]));
            }
        }

        $operation->parameters = [...$conventional, ...$parameters];
    }

    private function applyResponses(Analysis $analysis, OA\Operation $operation): void
    {
        $responses = Generator::isDefault($operation->responses) ? [] : $operation->responses;

        foreach ($responses as $response) {
            if (! Generator::isDefault($response->ref)) {
                continue;
            }

            if (Str::startsWith((string) $response->response, '2')) {
                $this->addHeader($analysis, $response, 'Content-Language', 'ContentLanguage');
            }

            $this->addHeader($analysis, $response, 'Moers-Version', 'MoersVersion');
        }

        $codes = array_map(fn (OA\Response $response): string => (string) $response->response, $responses);

        if (! in_array('400', $codes, true)) {
            $responses[] = $this->annotate($analysis, new OA\Response([
                'response' => 400,
                'ref' => '#/components/responses/UnknownVersion',
                '_context' => $this->context($operation),
            ]));
        }

        usort($responses, fn (OA\Response $a, OA\Response $b): int => strcmp((string) $a->response, (string) $b->response));

        $operation->responses = $responses;
    }

    private function applySecurity(OA\Operation $operation, Route $route): void
    {
        if (! Generator::isDefault($operation->security)) {
            return;
        }

        $requiresAuth = collect($route->gatherMiddleware())
            ->contains(fn (mixed $middleware): bool => is_string($middleware) && Str::startsWith($middleware, 'auth'));

        if (! $requiresAuth) {
            $operation->security = [];
        }
    }

    private function addHeader(Analysis $analysis, OA\Response $response, string $name, string $component): void
    {
        $headers = Generator::isDefault($response->headers) ? [] : $response->headers;

        foreach ($headers as $header) {
            if ($header->header === $name) {
                return;
            }
        }

        array_unshift($headers, $this->annotate($analysis, new OA\Header([
            'header' => $name,
            'ref' => "#/components/headers/{$component}",
            '_context' => $this->context($response),
        ])));

        $response->headers = $headers;
    }

    /**
     * @template T of OA\AbstractAnnotation
     *
     * @param  T  $annotation
     * @return T
     */
    private function annotate(Analysis $analysis, OA\AbstractAnnotation $annotation): OA\AbstractAnnotation
    {
        $analysis->addAnnotation($annotation, $annotation->_context);

        return $annotation;
    }

    private function context(OA\AbstractAnnotation $parent): Context
    {
        return new Context(['generated' => true, 'nested' => $parent], $parent->_context);
    }
}

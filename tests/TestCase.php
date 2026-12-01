<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Osteel\OpenApi\Testing\Exceptions\ValidationException;
use Osteel\OpenApi\Testing\ValidatorBuilder;
use Osteel\OpenApi\Testing\ValidatorInterface;
use PHPUnit\Framework\Assert;
use Symfony\Component\Yaml\Yaml;

abstract class TestCase extends BaseTestCase
{
    /**
     * Whether responses of documented API routes are checked against openapi.yml.
     */
    protected bool $validatesOpenApiResponses = true;

    private static ?ValidatorInterface $openApiValidator = null;

    /**
     * The documented operations, keyed by operationId (the route name).
     *
     * @var array<string, array{path: string, method: string}>|null
     */
    private static ?array $openApiOperations = null;

    /**
     * Every response of a documented API route must match its operation in openapi.yml, so the
     * spec cannot drift from what the API actually returns.
     *
     * {@inheritDoc}
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

        if ($this->validatesOpenApiResponses) {
            $this->assertResponseMatchesOpenApiSpec($response);
        }

        return $response;
    }

    /**
     * Skip the contract check, for tests that swap a route's behaviour on purpose.
     */
    protected function withoutOpenApiValidation(): static
    {
        $this->validatesOpenApiResponses = false;

        return $this;
    }

    protected function assertResponseMatchesOpenApiSpec(TestResponse $response): void
    {
        $routeName = $response->baseRequest?->route()?->getName();
        $operation = $routeName === null ? null : (self::openApiOperations()[$routeName] ?? null);

        if ($operation === null) {
            return;
        }

        try {
            self::openApiValidator()->validate($response->baseResponse, $operation['path'], $operation['method']);
        } catch (ValidationException $exception) {
            Assert::fail("The response of [{$routeName}] does not match openapi.yml: {$exception->getMessage()}");
        }

        if ($response->baseResponse->getStatusCode() >= 400) {
            return;
        }

        try {
            self::openApiValidator()->validate($response->baseRequest, $operation['path'], $operation['method']);
        } catch (ValidationException $exception) {
            Assert::fail("[{$routeName}] accepted a request that openapi.yml does not allow: {$exception->getMessage()}");
        }
    }

    private static function openApiValidator(): ValidatorInterface
    {
        return self::$openApiValidator ??= ValidatorBuilder::fromYamlFile(dirname(__DIR__).'/openapi.yml')->getValidator();
    }

    /**
     * @return array<string, array{path: string, method: string}>
     */
    private static function openApiOperations(): array
    {
        if (self::$openApiOperations !== null) {
            return self::$openApiOperations;
        }

        $operations = [];

        foreach (Yaml::parseFile(dirname(__DIR__).'/openapi.yml')['paths'] ?? [] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (is_array($operation) && isset($operation['operationId'])) {
                    $operations[$operation['operationId']] = ['path' => $path, 'method' => $method];
                }
            }
        }

        return self::$openApiOperations = $operations;
    }
}

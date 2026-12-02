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
     * The committed API documents. A strict document's responses may not contain undocumented
     * fields: its object schemas are closed for the check unless they say otherwise. The
     * published document stays open, so clients tolerate fields added later.
     *
     * @var array<string, bool>
     */
    private const OPEN_API_DOCUMENTS = [
        'openapi.yml' => false,
        'openapi-festival.yml' => true,
    ];

    /**
     * Whether responses of documented API routes are checked against their API document.
     */
    protected bool $validatesOpenApiResponses = true;

    /**
     * Per documented operation (the route name): its path, method and document.
     *
     * @var array<string, array{path: string, method: string, document: string}>|null
     */
    private static ?array $openApiOperations = null;

    /**
     * @var array<string, ValidatorInterface>
     */
    private static array $openApiValidators = [];

    /**
     * Every response of a documented API route must match its operation, so the documents
     * cannot drift from what the API actually returns.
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

        $validator = self::openApiValidator($operation['document']);

        try {
            $validator->validate($response->baseResponse, $operation['path'], $operation['method']);
        } catch (ValidationException $exception) {
            Assert::fail("The response of [{$routeName}] does not match {$operation['document']}: {$exception->getMessage()}");
        }

        if ($response->baseResponse->getStatusCode() >= 400) {
            return;
        }

        try {
            $validator->validate($response->baseRequest, $operation['path'], $operation['method']);
        } catch (ValidationException $exception) {
            Assert::fail("[{$routeName}] accepted a request that {$operation['document']} does not allow: {$exception->getMessage()}");
        }
    }

    private static function openApiValidator(string $document): ValidatorInterface
    {
        if (isset(self::$openApiValidators[$document])) {
            return self::$openApiValidators[$document];
        }

        $spec = Yaml::parseFile(dirname(__DIR__).'/'.$document);

        if (self::OPEN_API_DOCUMENTS[$document]) {
            $spec = self::closeObjectSchemas($spec);
        }

        return self::$openApiValidators[$document] = ValidatorBuilder::fromYaml(Yaml::dump($spec, 64, 2, Yaml::DUMP_OBJECT_AS_MAP))->getValidator();
    }

    /**
     * Sets `additionalProperties: false` on every object schema with properties that does not
     * set it itself.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private static function closeObjectSchemas(array $node): array
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = self::closeObjectSchemas($value);
            }
        }

        if (isset($node['properties']) && is_array($node['properties']) && ! array_key_exists('additionalProperties', $node)) {
            $node['additionalProperties'] = false;
        }

        return $node;
    }

    /**
     * @return array<string, array{path: string, method: string, document: string}>
     */
    private static function openApiOperations(): array
    {
        if (self::$openApiOperations !== null) {
            return self::$openApiOperations;
        }

        $operations = [];

        foreach (array_keys(self::OPEN_API_DOCUMENTS) as $document) {
            foreach (Yaml::parseFile(dirname(__DIR__).'/'.$document)['paths'] ?? [] as $path => $methods) {
                foreach ($methods as $method => $operation) {
                    if (is_array($operation) && isset($operation['operationId'])) {
                        $operations[$operation['operationId']] = ['path' => $path, 'method' => $method, 'document' => $document];
                    }
                }
            }
        }

        return self::$openApiOperations = $operations;
    }
}

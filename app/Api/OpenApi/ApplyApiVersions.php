<?php

namespace App\Api\OpenApi;

use App\Api\ApiVersion;
use App\Api\VersionChange;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;

/**
 * Fills the version details of the spec from config/api.php, so they can't drift from the
 * versions the API actually serves: info.version is the latest version, the Moers-Version
 * parameter and header list every released version, the `{changelog}` placeholder in
 * info.description lists the changes each version introduced, and every operation lists the
 * changes that affect it, in its description and in `x-moers-version-changes`.
 */
class ApplyApiVersions
{
    public const CHANGELOG_PLACEHOLDER = '{changelog}';

    public function __invoke(Analysis $analysis): void
    {
        $openApi = $analysis->openapi;

        if ($openApi === null) {
            return;
        }

        $supported = ApiVersion::supported();
        $latest = ApiVersion::latest()->value;

        if ($openApi->info instanceof OA\Info) {
            $openApi->info->version = $latest;

            if (is_string($openApi->info->description)) {
                $openApi->info->description = str_replace(
                    self::CHANGELOG_PLACEHOLDER,
                    $this->changelog(),
                    $openApi->info->description,
                );
            }
        }

        foreach ($analysis->getAnnotationsOfType(OA\Operation::class) as $operation) {
            $this->describeVersionChanges($operation);
        }

        if (! $openApi->components instanceof OA\Components) {
            return;
        }

        foreach ($this->annotations($openApi->components->parameters) as $parameter) {
            if ($parameter->parameter === 'MoersVersion' && $parameter->schema instanceof OA\Schema) {
                $parameter->schema->enum = $supported;
                $parameter->schema->default = $supported[0];
            }
        }

        foreach ($this->annotations($openApi->components->headers) as $header) {
            if ($header->header === 'MoersVersion' && $header->schema instanceof OA\Schema) {
                $header->schema->enum = $supported;
            }
        }
    }

    /**
     * The changes that affect the route of an operation, newest first.
     *
     * @return list<array{version: string, description: string}>
     */
    public function changesFor(string $routeName): array
    {
        $changes = [];

        foreach (array_reverse(ApiVersion::supported()) as $version) {
            foreach ($this->changesOf($version) as $change) {
                if ($change->affectsRoute($routeName)) {
                    $changes[] = ['version' => $version, 'description' => $change->description()];
                }
            }
        }

        return $changes;
    }

    /**
     * The released versions, newest first, each with the changes it introduced.
     */
    public function changelog(): string
    {
        $oldest = ApiVersion::oldest()->value;

        return collect(array_reverse(ApiVersion::supported()))
            ->map(function (string $version) use ($oldest): string {
                $changes = collect($this->changesOf($version))
                    ->map(fn (VersionChange $change): string => "  - {$change->description()}");

                if ($changes->isEmpty()) {
                    return "- `{$version}`: ".($version === $oldest ? 'Baseline.' : 'No breaking changes.');
                }

                return "- `{$version}`:\n".$changes->implode("\n");
            })
            ->implode("\n");
    }

    private function describeVersionChanges(OA\Operation $operation): void
    {
        if (! is_string($operation->operationId)) {
            return;
        }

        $changes = $this->changesFor($operation->operationId);

        if ($changes === []) {
            return;
        }

        $list = collect($changes)
            ->map(fn (array $change): string => "- `{$change['version']}`: {$change['description']}")
            ->implode("\n");

        $operation->description = trim(
            (Generator::isDefault($operation->description) ? '' : $operation->description)
            ."\n\n**Changed in versions**\n\n".$list
        );
        $operation->x = [
            ...(Generator::isDefault($operation->x) ? [] : $operation->x),
            'moers-version-changes' => $changes,
        ];
    }

    /**
     * @return list<VersionChange>
     */
    private function changesOf(string $version): array
    {
        return array_map(
            fn (string $change): VersionChange => app($change),
            array_values(config("api.versions.{$version}", [])),
        );
    }

    /**
     * @template T of OA\AbstractAnnotation
     *
     * @param  array<int, T>|string  $annotations
     * @return array<int, T>
     */
    private function annotations(array|string $annotations): array
    {
        return Generator::isDefault($annotations) || ! is_array($annotations) ? [] : $annotations;
    }
}

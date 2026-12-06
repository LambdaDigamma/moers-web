<?php

namespace Modules\Content\Entries;

use Modules\Content\Blueprints\Blueprint;
use RuntimeException;

/**
 * How a localization's values come about, per top-level field: the values of its origin (and the
 * origin's origin, …), replaced by the fields the localization stores itself. A replicator or
 * Bard field is replaced as a whole. Fields that are not localizable always come from the root
 * origin. Pure: it works on the data arrays it is given and runs no queries.
 */
final class EntryInheritance
{
    public const int MAX_DEPTH = 8;

    /**
     * @param  list<array<string, mixed>>  $chain  the stored data of the entry first, then of its origin, up to the root
     * @return array<string, mixed>
     */
    public function resolve(array $chain, Blueprint $blueprint): array
    {
        $this->assertDepth($chain);

        $values = [];

        foreach (array_reverse($chain) as $level => $data) {
            $values = array_replace($values, $level === 0 ? $data : $this->localizable($data, $blueprint));
        }

        return $values;
    }

    /**
     * The fields a localization overrides: the localizable fields it stores itself. An origin
     * overrides nothing.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function overridden(array $data, Blueprint $blueprint, bool $isLocalization): array
    {
        if (! $isLocalization) {
            return [];
        }

        $handles = array_keys($this->localizable($data, $blueprint));
        sort($handles);

        return $handles;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function localizable(array $data, Blueprint $blueprint): array
    {
        return array_filter($data, fn (string $handle): bool => $blueprint->isLocalizable($handle), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  list<array<string, mixed>>  $chain
     */
    private function assertDepth(array $chain): void
    {
        if ($chain === [] || count($chain) > self::MAX_DEPTH) {
            throw new RuntimeException('An entry must have between 1 and '.self::MAX_DEPTH.' levels of origins.');
        }
    }
}

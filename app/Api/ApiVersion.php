<?php

namespace App\Api;

use InvalidArgumentException;

/**
 * The dated API version a request is pinned to.
 */
final class ApiVersion
{
    public function __construct(public readonly string $value)
    {
        if (! self::isKnown($value)) {
            throw new InvalidArgumentException("Unknown API version [{$value}].");
        }
    }

    public static function oldest(): self
    {
        return new self(self::supported()[0]);
    }

    public static function latest(): self
    {
        $versions = self::supported();

        return new self(end($versions));
    }

    public static function isKnown(string $value): bool
    {
        return in_array($value, self::supported(), true);
    }

    /**
     * All released versions, oldest first.
     *
     * @return list<string>
     */
    public static function supported(): array
    {
        $versions = array_map('strval', array_keys(config('api.versions', [])));
        sort($versions);

        return $versions;
    }

    public function isBefore(string $version): bool
    {
        return $this->value < $version;
    }

    public function isAtLeast(string $version): bool
    {
        return $this->value >= $version;
    }

    /**
     * The changes of every version newer than this one, newest first, which turn a latest-shape
     * response into the shape of this version when applied in order.
     *
     * @return list<VersionChange>
     */
    public function changesToDowngrade(): array
    {
        $changes = [];

        foreach (array_reverse(self::supported()) as $version) {
            if ($version <= $this->value) {
                break;
            }

            foreach (config("api.versions.{$version}", []) as $change) {
                $changes[] = app($change);
            }
        }

        return $changes;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

<?php

namespace Modules\Content\Support;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the YAML definition files. Objects, PHP constants and custom tags are refused, so a
 * definition can only hold plain data.
 */
final class YamlFile
{
    /**
     * @return array<string, mixed>
     */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw InvalidContentDefinition::at($path, 'The file does not exist.');
        }

        try {
            $contents = Yaml::parseFile($path, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            throw InvalidContentDefinition::at($path, $exception->getMessage());
        }

        if ($contents === null) {
            return [];
        }

        if (! is_array($contents) || ($contents !== [] && array_is_list($contents))) {
            throw InvalidContentDefinition::at($path, 'Expected a mapping at the top level.');
        }

        return $contents;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $allowed
     */
    public static function assertKeys(array $values, array $allowed, string $context): void
    {
        $unknown = array_diff(array_map('strval', array_keys($values)), $allowed);

        if ($unknown !== []) {
            throw InvalidContentDefinition::at($context, 'Unknown key(s) '.implode(', ', $unknown).'. Allowed: '.implode(', ', $allowed).'.');
        }
    }

    public static function assertMap(mixed $value, string $context): void
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw InvalidContentDefinition::at($context, 'Expected a mapping.');
        }
    }

    public static function assertHandle(mixed $value, string $context): void
    {
        if (! is_string($value) || preg_match('/^[a-z][a-z0-9_]*$/D', $value) !== 1) {
            throw InvalidContentDefinition::at($context, 'Expected a lowercase handle (letters, digits and underscores), got '.json_encode($value).'.');
        }
    }

    public static function assertText(mixed $value, string $context): string
    {
        if (! is_string($value)) {
            throw InvalidContentDefinition::at($context, 'Expected text.');
        }

        return $value;
    }

    public static function assertBoolean(mixed $value, string $context): bool
    {
        if (! is_bool($value)) {
            throw InvalidContentDefinition::at($context, 'Expected true or false.');
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    public static function assertHandleList(mixed $value, string $context): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            throw InvalidContentDefinition::at($context, 'Expected a non-empty list of handles.');
        }

        foreach ($value as $index => $handle) {
            self::assertHandle($handle, $context.'.'.$index);
        }

        if (count(array_unique($value)) !== count($value)) {
            throw InvalidContentDefinition::at($context, 'The list contains a handle twice.');
        }

        return $value;
    }
}

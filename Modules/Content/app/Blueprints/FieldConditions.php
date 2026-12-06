<?php

namespace Modules\Content\Blueprints;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\Fieldtype;

/**
 * The `if` and `unless` conditions of a field. A condition maps sibling field handles to what
 * they must be, and all of them must hold (`if`) or not all of them (`unless`). Only three
 * checks exist: equality with a plain value (`layout: grid`, `featured: true`, `columns: 3`),
 * `empty` and `not empty`. Anything else is refused when the blueprint is compiled. A hidden
 * field is neither validated nor stored.
 *
 * @phpstan-import-type CompiledField from Fieldtype
 */
final class FieldConditions
{
    public const array KEYS = ['if', 'unless'];

    private const string PLAIN_VALUE = '/^[A-Za-z0-9_.-]{1,100}$/D';

    /**
     * @return array<string, scalar>
     */
    public static function compile(mixed $conditions, string $context): array
    {
        if (! is_array($conditions) || $conditions === [] || array_is_list($conditions)) {
            throw InvalidContentDefinition::at($context, 'Expected a non-empty mapping of field handles to values.');
        }

        foreach ($conditions as $handle => $condition) {
            if (! is_string($handle) || preg_match('/^[a-z][a-z0-9_]*$/D', $handle) !== 1) {
                throw InvalidContentDefinition::at($context, 'Conditions can only refer to fields next to this one, got '.json_encode($handle).'.');
            }

            if (! self::isSupported($condition)) {
                throw InvalidContentDefinition::at($context.'.'.$handle, 'Expected a plain value (letters, digits, "_", "-", "."), true, false, a number, "empty" or "not empty", got '.json_encode($condition).'.');
            }
        }

        return $conditions;
    }

    /**
     * @param  CompiledField  $field
     * @param  array<string, mixed>  $values  the values next to the field
     */
    public static function visible(array $field, array $values): bool
    {
        foreach (self::KEYS as $key) {
            if (! isset($field[$key])) {
                continue;
            }

            $results = [];

            foreach ($field[$key] as $handle => $condition) {
                $results[] = self::matches($values[$handle] ?? null, $condition);
            }

            $passes = ! in_array(false, $results, true);

            if ($key === 'unless' ? $passes : ! $passes) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  CompiledField  $field
     * @return list<string>
     */
    public static function references(array $field): array
    {
        $handles = [];

        foreach (self::KEYS as $key) {
            $handles = [...$handles, ...array_keys($field[$key] ?? [])];
        }

        return array_values(array_unique($handles));
    }

    private static function isSupported(mixed $condition): bool
    {
        return is_bool($condition)
            || is_int($condition)
            || is_float($condition)
            || in_array($condition, ['empty', 'not empty'], true)
            || (is_string($condition) && preg_match(self::PLAIN_VALUE, $condition) === 1);
    }

    private static function matches(mixed $value, mixed $condition): bool
    {
        $empty = $value === null || $value === '' || $value === [];

        if ($condition === 'empty') {
            return $empty;
        }

        if ($condition === 'not empty') {
            return ! $empty;
        }

        return self::equals($value, $condition);
    }

    private static function equals(mixed $value, mixed $condition): bool
    {
        $condition = match ($condition) {
            'true' => true,
            'false' => false,
            default => $condition,
        };

        if (is_bool($condition)) {
            return $value === $condition;
        }

        if (is_numeric($value) && is_numeric($condition)) {
            return (float) $value === (float) $condition;
        }

        return is_scalar($value) && (string) $value === (string) $condition;
    }
}

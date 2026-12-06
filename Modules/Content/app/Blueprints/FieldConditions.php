<?php

namespace Modules\Content\Blueprints;

use Modules\Content\Exceptions\InvalidContentDefinition;

/**
 * The `if`, `if_any`, `unless` and `unless_any` conditions of a field. A condition maps sibling
 * field handles to a value: equality (`layout: grid`), `not grid`, `empty` or `not empty`. Other
 * operators are refused. A hidden field is neither validated nor stored.
 */
final class FieldConditions
{
    public const array KEYS = ['if', 'if_any', 'unless', 'unless_any'];

    private const string UNSUPPORTED_OPERATOR = '/^(?:contains|contains_any|doesnt_contain|includes|includes_any|doesnt_include|in|not_in|starts_with|doesnt_start_with|ends_with|doesnt_end_with|custom|is|isnt|equals|not_equals|===|!==|==|!=|<>|>=|<=|>|<)\s/i';

    /**
     * @return array<string, scalar|null>
     */
    public static function compile(mixed $conditions, string $context): array
    {
        if (! is_array($conditions) || $conditions === [] || array_is_list($conditions)) {
            throw InvalidContentDefinition::at($context, 'Expected a non-empty mapping of field handles to values.');
        }

        foreach ($conditions as $handle => $condition) {
            if (! is_string($handle) || preg_match('/^[a-z][a-z0-9_]*$/', $handle) !== 1) {
                throw InvalidContentDefinition::at($context, 'Conditions can only refer to fields next to this one, got '.json_encode($handle).'.');
            }

            if (! is_scalar($condition) && $condition !== null) {
                throw InvalidContentDefinition::at($context.'.'.$handle, 'Expected a single value.');
            }

            if (is_string($condition) && preg_match(self::UNSUPPORTED_OPERATOR, $condition) === 1) {
                throw InvalidContentDefinition::at($context.'.'.$handle, 'Only equality, "not x", "empty" and "not empty" are supported.');
            }
        }

        return $conditions;
    }

    /**
     * @param  array<string, mixed>  $field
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

            $passes = str_ends_with($key, '_any') ? in_array(true, $results, true) : ! in_array(false, $results, true);

            if (str_starts_with($key, 'unless')) {
                $passes = ! $passes;
            }

            if (! $passes) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $field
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

    private static function matches(mixed $value, mixed $condition): bool
    {
        $empty = $value === null || $value === '' || $value === [];

        if ($condition === 'empty') {
            return $empty;
        }

        if ($condition === 'not empty') {
            return ! $empty;
        }

        if (is_string($condition) && str_starts_with($condition, 'not ')) {
            return ! self::equals($value, substr($condition, 4));
        }

        return self::equals($value, $condition);
    }

    private static function equals(mixed $value, mixed $condition): bool
    {
        $condition = match ($condition) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => $condition,
        };

        if (is_bool($condition) || $condition === null) {
            return $value === $condition;
        }

        if (is_numeric($value) && is_numeric($condition)) {
            return (float) $value === (float) $condition;
        }

        return is_scalar($value) && (string) $value === (string) $condition;
    }
}

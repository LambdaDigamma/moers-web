<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;

/**
 * A whole number, optionally between `min` and `max`.
 */
class IntegerFieldtype extends Fieldtype
{
    public function configKeys(): array
    {
        return ['min', 'max'];
    }

    public function compileConfig(array $config, string $context): array
    {
        foreach (['min', 'max'] as $key) {
            if (array_key_exists($key, $config) && ! is_int($config[$key])) {
                throw InvalidContentDefinition::at($context.'.'.$key, 'Expected a whole number.');
            }
        }

        if (isset($config['min'], $config['max']) && $config['min'] > $config['max']) {
            throw InvalidContentDefinition::at($context, 'min must not be greater than max.');
        }

        return $config;
    }

    public function acceptsDefault(mixed $value, array $field): bool
    {
        return is_int($value)
            && $value >= ($field['config']['min'] ?? PHP_INT_MIN)
            && $value <= ($field['config']['max'] ?? PHP_INT_MAX);
    }

    protected function baseRules(): array
    {
        return ['integer'];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (is_string($value) && preg_match('/^-?[0-9]{1,18}$/D', $value) === 1) {
            $value = (int) $value;
        }

        if (! is_int($value)) {
            $this->invalid($context, 'Gib eine ganze Zahl ein.');
        }

        $min = $field['config']['min'] ?? null;
        $max = $field['config']['max'] ?? null;

        if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
            $this->invalid($context, match (true) {
                $min !== null && $max !== null => "Gib eine Zahl von {$min} bis {$max} ein.",
                $min !== null => "Gib eine Zahl ab {$min} ein.",
                default => "Gib eine Zahl bis {$max} ein.",
            });
        }

        return $value;
    }
}

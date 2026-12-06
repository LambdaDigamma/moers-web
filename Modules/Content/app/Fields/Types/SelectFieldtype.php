<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;

/**
 * One of a fixed set of `options` (value → label; a list uses each value as its label).
 */
class SelectFieldtype extends Fieldtype
{
    public function configKeys(): array
    {
        return ['options'];
    }

    public function compileConfig(array $config, string $context): array
    {
        $options = $config['options'] ?? null;

        if (! is_array($options) || $options === []) {
            throw InvalidContentDefinition::at($context.'.options', 'Expected at least one option.');
        }

        $normalised = [];

        foreach ($options as $value => $label) {
            if (array_is_list($options)) {
                $value = $label;
            }

            if (! is_string($value) && ! is_int($value) || ! is_string($label) && ! is_int($label)) {
                throw InvalidContentDefinition::at($context.'.options', 'Options must be text.');
            }

            $normalised[(string) $value] = (string) $label;
        }

        return ['options' => $normalised];
    }

    public function acceptsDefault(mixed $value, array $field): bool
    {
        return is_string($value) && array_key_exists($value, $field['config']['options']);
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_string($value) || ! array_key_exists($value, $field['config']['options'])) {
            $this->invalid($context, 'Choose one of the options.');
        }

        return $value;
    }
}

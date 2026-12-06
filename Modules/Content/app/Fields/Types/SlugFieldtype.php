<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;

/**
 * Lowercase words joined by hyphens. `from` names the field the editor derives it from.
 */
class SlugFieldtype extends Fieldtype
{
    public function configKeys(): array
    {
        return ['from', 'generate'];
    }

    public function compileConfig(array $config, string $context): array
    {
        if (array_key_exists('from', $config) && (! is_string($config['from']) || preg_match('/^[a-z][a-z0-9_]*$/D', $config['from']) !== 1)) {
            throw InvalidContentDefinition::at($context.'.from', 'Expected a field handle.');
        }

        if (array_key_exists('generate', $config) && ! is_bool($config['generate'])) {
            throw InvalidContentDefinition::at($context.'.generate', 'Expected true or false.');
        }

        return $config;
    }

    public function acceptsDefault(mixed $value, array $field): bool
    {
        return is_string($value) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) === 1;
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_string($value) || strlen($value) > 200 || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) !== 1) {
            $this->invalid($context, 'Verwende Kleinbuchstaben, Ziffern und einzelne Bindestriche.');
        }

        return $value;
    }
}

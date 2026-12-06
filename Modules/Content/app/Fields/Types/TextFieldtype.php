<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;

/**
 * A single line of text. `character_limit` caps its length.
 */
class TextFieldtype extends Fieldtype
{
    public function configKeys(): array
    {
        return ['placeholder', 'character_limit'];
    }

    public function compileConfig(array $config, string $context): array
    {
        if (array_key_exists('placeholder', $config) && ! is_string($config['placeholder'])) {
            throw InvalidContentDefinition::at($context.'.placeholder', 'Expected text.');
        }

        if (array_key_exists('character_limit', $config) && (! is_int($config['character_limit']) || $config['character_limit'] < 1)) {
            throw InvalidContentDefinition::at($context.'.character_limit', 'Expected a positive whole number.');
        }

        return $config;
    }

    public function acceptsDefault(mixed $value, array $field): bool
    {
        return is_string($value);
    }

    protected function baseRules(): array
    {
        return ['string'];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_string($value)) {
            $this->invalid($context, 'Gib einen Text ein.');
        }

        if ($this->singleLine() && preg_match('/[\r\n]/', $value) === 1) {
            $this->invalid($context, 'Gib eine einzelne Textzeile ein.');
        }

        $limit = $field['config']['character_limit'] ?? null;

        if ($limit !== null && mb_strlen($value) > $limit) {
            $this->invalid($context, "Verwende höchstens {$limit} Zeichen.");
        }

        return $value;
    }

    protected function singleLine(): bool
    {
        return true;
    }
}

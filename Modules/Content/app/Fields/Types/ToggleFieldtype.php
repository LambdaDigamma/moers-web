<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;

/**
 * On or off.
 */
class ToggleFieldtype extends Fieldtype
{
    public function acceptsDefault(mixed $value, array $field): bool
    {
        return is_bool($value);
    }

    public function default(array $field): mixed
    {
        return $field['default'] ?? false;
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_bool($value)) {
            $this->invalid($context, 'Wähle an oder aus.');
        }

        return $value;
    }
}

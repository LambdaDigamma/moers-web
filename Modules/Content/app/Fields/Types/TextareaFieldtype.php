<?php

namespace Modules\Content\Fields\Types;

/**
 * Plain text over several lines.
 */
class TextareaFieldtype extends TextFieldtype
{
    protected function singleLine(): bool
    {
        return false;
    }
}

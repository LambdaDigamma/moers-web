<?php

namespace Modules\Content\Exceptions;

use InvalidArgumentException;

/**
 * A YAML definition (sites, blueprint, fieldset, collection or global set config) is missing,
 * unreadable or uses something the engine does not support. The message names the file and the
 * path inside it, so the developer who wrote it can fix it.
 */
class InvalidContentDefinition extends InvalidArgumentException
{
    public static function at(string $context, string $message): self
    {
        return new self("Invalid content definition at {$context}: {$message}");
    }
}

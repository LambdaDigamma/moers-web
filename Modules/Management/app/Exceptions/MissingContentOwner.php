<?php

namespace Modules\Management\Exceptions;

use RuntimeException;

/**
 * An importer or an admin page wanted to give content to one of the organisations in
 * config/cms.php, but there is no organisation with that slug. The migrations create both, so
 * this means they did not run or the organisation was deleted.
 */
class MissingContentOwner extends RuntimeException
{
    public static function forSlug(string $slug, string $configKey): self
    {
        return new self("There is no organisation with the slug '{$slug}' (config '{$configKey}') to own the content. Run the migrations, which create it, or restore it.");
    }
}

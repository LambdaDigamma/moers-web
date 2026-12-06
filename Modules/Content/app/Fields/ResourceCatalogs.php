<?php

namespace Modules\Content\Fields;

use Closure;
use Modules\Content\Collections\Collections;
use Modules\Content\Entries\EntryCatalog;

/**
 * The catalogs relationship fields check their ids against, by resource name. Every collection
 * is a resource of its own (`pages`); other modules register theirs, such as `feeds` or `posts`.
 */
final class ResourceCatalogs
{
    /**
     * @var array<string, ResourceCatalog|Closure(): ResourceCatalog>
     */
    private array $catalogs = [];

    public function __construct(private readonly Collections $collections) {}

    /**
     * @param  ResourceCatalog|Closure(): ResourceCatalog  $catalog
     */
    public function register(string $resource, ResourceCatalog|Closure $catalog): void
    {
        $this->catalogs[$resource] = $catalog;
    }

    public function get(string $resource): ?ResourceCatalog
    {
        if (array_key_exists($resource, $this->catalogs)) {
            $catalog = $this->catalogs[$resource];

            return $this->catalogs[$resource] = $catalog instanceof Closure ? $catalog() : $catalog;
        }

        if ($this->collections->exists($resource)) {
            return $this->catalogs[$resource] = new EntryCatalog($resource);
        }

        return null;
    }
}

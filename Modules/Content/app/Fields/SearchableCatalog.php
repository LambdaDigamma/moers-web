<?php

namespace Modules\Content\Fields;

use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;

/**
 * A catalog too large to list, which the editor searches instead.
 */
interface SearchableCatalog extends ResourceCatalog
{
    /**
     * At most a page of items matching the term, best first.
     *
     * @return list<array{id: string, title: string, published?: bool}>
     */
    public function search(Organisation $organisation, string $term, Site $site): array;
}

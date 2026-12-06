<?php

namespace Modules\Content\Fields;

use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;

/**
 * A catalog small enough to offer all its items in the editor, as checkboxes or a select.
 */
interface ListableCatalog extends ResourceCatalog
{
    /**
     * @return list<array{id: string, title: string}>
     */
    public function all(Organisation $organisation, Site $site): array;
}

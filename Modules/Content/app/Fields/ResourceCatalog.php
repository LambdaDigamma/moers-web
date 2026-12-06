<?php

namespace Modules\Content\Fields;

use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;

/**
 * What a relationship field needs to know about the things it points at, such as the entries of
 * a collection, feeds or posts. A fieldtype never queries tables itself; it asks the catalog the
 * caller supplied, which only answers for the organisation that owns the content.
 */
interface ResourceCatalog
{
    /**
     * The prefix of references to this resource, as in `entry::{id}` or `post::{id}`.
     */
    public function referenceType(): string;

    /**
     * The ids among the given ones that exist and belong to the organisation.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function owned(Organisation $organisation, array $ids): array;

    /**
     * A short description of each resource for the editor, in the order of the ids, leaving out
     * ids that do not exist (any more). Catalogs of things that can be unpublished say whether each one is.
     *
     * @param  list<string>  $ids
     * @return list<array{id: string, title: string, published?: bool}>
     */
    public function describe(Organisation $organisation, array $ids, Site $site): array;
}

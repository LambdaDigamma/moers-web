<?php

namespace Modules\Content\Tests\Support;

use Modules\Content\Fields\ResourceCatalog;
use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;

/**
 * A catalog of resources with fixed ids, all owned by one organisation.
 */
final readonly class FakeCatalog implements ResourceCatalog
{
    /**
     * @param  array<string, string>  $items  id → title
     */
    public function __construct(
        private Organisation $owner,
        private array $items,
        private string $referenceType = 'post',
    ) {}

    public function referenceType(): string
    {
        return $this->referenceType;
    }

    public function owned(Organisation $organisation, array $ids): array
    {
        if (! $organisation->is($this->owner)) {
            return [];
        }

        return array_values(array_filter($ids, fn (string $id): bool => array_key_exists($id, $this->items)));
    }

    public function describe(Organisation $organisation, array $ids, Site $site): array
    {
        return array_map(
            fn (string $id): array => ['id' => $id, 'title' => $this->items[$id]],
            $this->owned($organisation, $ids),
        );
    }
}

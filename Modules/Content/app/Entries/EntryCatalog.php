<?php

namespace Modules\Content\Entries;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\Content\Fields\ListableCatalog;
use Modules\Content\Models\Entry;
use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;

/**
 * The entries of one collection as a resource for relationship fields. Entries are picked by
 * the id of their origin, which stays the same in every site.
 */
final readonly class EntryCatalog implements ListableCatalog
{
    public function __construct(private string $collection) {}

    public function referenceType(): string
    {
        return 'entry';
    }

    public function owned(Organisation $organisation, array $ids): array
    {
        $uuids = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));

        if ($uuids === []) {
            return [];
        }

        $found = Entry::query()
            ->ownedBy($organisation)
            ->where('collection', $this->collection)
            ->whereNull('origin_id')
            ->whereIn('id', $uuids)
            ->pluck('id')
            ->all();

        return array_values(array_intersect($ids, $found));
    }

    public function all(Organisation $organisation, Site $site): array
    {
        $ids = Entry::query()
            ->ownedBy($organisation)
            ->where('collection', $this->collection)
            ->whereNull('origin_id')
            ->pluck('id')
            ->all();

        $items = $this->describe($organisation, $ids, $site);
        usort($items, fn (array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));

        return $items;
    }

    public function describe(Organisation $organisation, array $ids, Site $site): array
    {
        $origins = Entry::query()
            ->ownedBy($organisation)
            ->where('collection', $this->collection)
            ->whereNull('origin_id')
            ->whereIn('id', $this->owned($organisation, $ids))
            ->with(['localizations' => fn (HasMany $query): HasMany => $query->where('site', $site->handle)])
            ->get()
            ->keyBy('id');

        $items = [];

        foreach ($ids as $id) {
            $origin = $origins->get($id);

            if ($origin === null) {
                continue;
            }

            $localization = $origin->localizations->first();
            $title = $localization?->data['title'] ?? $origin->data['title'] ?? $origin->slug ?? $id;

            $items[] = ['id' => $id, 'title' => (string) $title];
        }

        return $items;
    }
}

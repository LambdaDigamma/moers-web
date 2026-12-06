<?php

namespace Modules\News\Pages;

use Modules\Content\Fields\ListableCatalog;
use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;

/**
 * The feeds of an organisation, as the `feeds` resource of entries fields: the sources of a
 * page's feed sections.
 */
final readonly class FeedCatalog implements ListableCatalog
{
    public function referenceType(): string
    {
        return 'feed';
    }

    public function owned(Organisation $organisation, array $ids): array
    {
        $keys = PostCatalog::numericIds($ids);

        if ($keys === []) {
            return [];
        }

        $found = Feed::query()->ownedBy($organisation)->whereKey($keys)->pluck('id')->map(fn (int $id): string => (string) $id)->all();

        return array_values(array_intersect($ids, $found));
    }

    public function describe(Organisation $organisation, array $ids, Site $site): array
    {
        $feeds = Feed::query()->ownedBy($organisation)->whereKey(PostCatalog::numericIds($ids))->get()->keyBy('id');
        $items = [];

        foreach ($ids as $id) {
            $feed = $feeds->get((int) $id);

            if ($feed !== null) {
                $items[] = ['id' => $id, 'title' => $this->name($feed, $site)];
            }
        }

        return $items;
    }

    public function all(Organisation $organisation, Site $site): array
    {
        return Feed::query()
            ->ownedBy($organisation)
            ->get()
            ->map(fn (Feed $feed): array => ['id' => (string) $feed->id, 'title' => $this->name($feed, $site)])
            ->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    private function name(Feed $feed, Site $site): string
    {
        $name = $feed->getTranslation('name', $site->lang);

        return is_string($name) && $name !== '' ? $name : ($feed->identifier ?? '#'.$feed->id);
    }
}

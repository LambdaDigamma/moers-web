<?php

namespace Modules\News\Pages;

use Illuminate\Database\Eloquent\Builder;
use Modules\Content\Fields\ResourceCatalog;
use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;

/**
 * The posts of an organisation's feeds, as the `posts` resource of entries and link fields:
 * exactly the posts the apps open as the organisation's articles (Post::scopeInFeedsOf).
 * Unpublished posts may be picked; a page shows them once they are published.
 */
final readonly class PostCatalog implements ResourceCatalog
{
    private const int SEARCH_RESULTS = 20;

    public function referenceType(): string
    {
        return 'post';
    }

    public function owned(Organisation $organisation, array $ids): array
    {
        $keys = self::numericIds($ids);

        if ($keys === []) {
            return [];
        }

        $found = $this->query($organisation)->whereKey($keys)->pluck('posts.id')->map(fn (int $id): string => (string) $id)->all();

        return array_values(array_intersect($ids, $found));
    }

    public function describe(Organisation $organisation, array $ids, Site $site): array
    {
        $posts = $this->query($organisation)->whereKey(self::numericIds($ids))->get()->keyBy('id');
        $items = [];

        foreach ($ids as $id) {
            $post = $posts->get((int) $id);

            if ($post !== null) {
                $items[] = $this->item($post, $site);
            }
        }

        return $items;
    }

    /**
     * Posts whose title contains the term (or with the term as id), newest first, for the
     * editor's post search.
     *
     * @return list<array{id: string, title: string, published: bool}>
     */
    public function search(Organisation $organisation, string $term, Site $site): array
    {
        $term = trim($term);
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        return $this->query($organisation)
            ->when($term !== '', fn (Builder $query): Builder => $query->where(fn (Builder $matches): Builder => $matches
                ->whereRaw('cast(posts.title as text) ilike ?', [$pattern])
                ->when(self::numericIds([$term]) !== [], fn (Builder $byId): Builder => $byId->orWhere('posts.id', (int) $term))))
            ->newestFirst()
            ->orderByDesc('posts.id')
            ->limit(self::SEARCH_RESULTS)
            ->get()
            ->map(fn (Post $post): array => $this->item($post, $site))
            ->all();
    }

    /**
     * The ids that can be keys of feeds or posts; anything else would break the query.
     *
     * @param  list<string>  $ids
     * @return list<int>
     */
    public static function numericIds(array $ids): array
    {
        return array_values(array_map('intval', array_filter($ids, fn (mixed $id): bool => is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/D', $id) === 1)));
    }

    /**
     * @return Builder<Post>
     */
    private function query(Organisation $organisation): Builder
    {
        return Post::query()->withNotPublished()->inFeedsOf($organisation);
    }

    /**
     * @return array{id: string, title: string, published: bool}
     */
    private function item(Post $post, Site $site): array
    {
        $title = $post->getTranslation('title', $site->lang);

        return [
            'id' => (string) $post->id,
            'title' => is_string($title) && $title !== '' ? $title : 'Beitrag #'.$post->id,
            'published' => $post->isPublished(),
        ];
    }
}

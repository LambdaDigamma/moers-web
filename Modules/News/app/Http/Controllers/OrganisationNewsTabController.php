<?php

namespace Modules\News\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Management\Models\Organisation;
use Modules\News\Http\Requests\ReorderNewsSectionsRequest;
use Modules\News\Http\Requests\SaveNewsSectionRequest;
use Modules\News\Models\Feed;
use Modules\News\Models\NewsSection;
use Modules\News\NewsTab\NewsSectionLayout;

/**
 * The organisation's news-tab page, for members: its sections, their feeds, layout and order. The
 * apps read the tab within a minute (the feed's cache).
 */
class OrganisationNewsTabController extends Controller
{
    public function index(Organisation $organisation): Response
    {
        $sections = NewsSection::query()
            ->ownedBy($organisation)
            ->inTabOrder()
            ->with('feeds')
            ->get()
            ->map(fn (NewsSection $section): array => [
                'id' => $section->id,
                'key' => $section->key,
                'title' => $section->getTranslation('title', app()->getLocale(), false) ?: null,
                'displayTitle' => $section->displayTitle(),
                'show_title' => $section->show_title,
                'layout' => $section->layout->value,
                'item_limit' => $section->item_limit,
                'manual_order' => $section->manual_order,
                'link_title' => $section->link_title,
                'link_url' => $section->link_url,
                'is_active' => $section->is_active,
                'feed_ids' => $section->feeds->modelKeys(),
            ]);

        return inertia('organisations/news-tab', [
            'sections' => $sections,
            'feeds' => Feed::query()
                ->ownedBy($organisation)
                ->orderBy('id')
                ->get()
                ->map(fn (Feed $feed): array => ['id' => $feed->id, 'name' => $feed->name ?: 'Ohne Namen'])
                ->all(),
            'layouts' => array_map(fn (NewsSectionLayout $layout): array => [
                'value' => $layout->value,
                'label' => $layout->label(),
                'description' => $layout->description(),
            ], NewsSectionLayout::cases()),
            'maxItems' => NewsSection::MAX_ITEMS,
            'canArrange' => request()->user()->can('arrangeNews', $organisation),
        ]);
    }

    public function store(SaveNewsSectionRequest $request, Organisation $organisation): RedirectResponse
    {
        DB::transaction(function () use ($request, $organisation): void {
            $section = new NewsSection;
            $section->organisation()->associate($organisation);
            $section->position = (int) NewsSection::query()->ownedBy($organisation)->max('position') + 1;
            $request->fill($section);
            $section->save();

            $this->syncFeeds($section, $request->feedIds());
        });

        Inertia::flash('success', 'Der Bereich wurde angelegt.');

        return redirect()->route('organisations.news-tab.index', $organisation);
    }

    public function update(SaveNewsSectionRequest $request, Organisation $organisation, int $section): RedirectResponse
    {
        $newsSection = $this->sectionOf($organisation, $section);

        DB::transaction(function () use ($request, $newsSection): void {
            $request->fill($newsSection);
            $newsSection->save();

            $this->syncFeeds($newsSection, $request->feedIds());
        });

        Inertia::flash('success', 'Der Bereich wurde gespeichert.');

        return redirect()->route('organisations.news-tab.index', $organisation);
    }

    public function destroy(Organisation $organisation, int $section): RedirectResponse
    {
        $this->sectionOf($organisation, $section)->delete();

        Inertia::flash('success', 'Der Bereich wurde entfernt.');

        return redirect()->route('organisations.news-tab.index', $organisation);
    }

    public function reorder(ReorderNewsSectionsRequest $request, Organisation $organisation): RedirectResponse
    {
        DB::transaction(function () use ($request, $organisation): void {
            foreach ($request->validated('section_ids') as $position => $id) {
                NewsSection::query()->ownedBy($organisation)->whereKey($id)->update(['position' => $position]);
            }
        });

        return redirect()->route('organisations.news-tab.index', $organisation);
    }

    /**
     * A section of the organisation in the URL; another organisation's section is not found.
     */
    private function sectionOf(Organisation $organisation, int $id): NewsSection
    {
        return NewsSection::query()->ownedBy($organisation)->findOrFail($id);
    }

    /**
     * @param  list<int>  $feedIds
     */
    private function syncFeeds(NewsSection $section, array $feedIds): void
    {
        $section->feeds()->sync(
            collect($feedIds)->mapWithKeys(fn (int $feedId, int $position): array => [$feedId => ['position' => $position]])->all()
        );
    }
}

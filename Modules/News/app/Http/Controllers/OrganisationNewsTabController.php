<?php

namespace Modules\News\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Content\Collections\Collections;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Screens\FixedScreens;
use Modules\Management\Models\Organisation;
use Modules\News\Http\Requests\ReorderNewsSectionsRequest;
use Modules\News\Http\Requests\SaveNewsSectionRequest;
use Modules\News\Models\Feed;
use Modules\News\Models\NewsSection;

/**
 * The sections of the organisation's former news tab. The tab is a page of the Pages tab now
 * (`news/feed` reads it); `index` leads there. The write actions remain until the sections are
 * removed.
 */
class OrganisationNewsTabController extends Controller
{
    /**
     * The news tab is a page now: the editor of the page the News screen shows, or the Pages tab
     * when it shows none.
     */
    public function index(Organisation $organisation, FixedScreens $screens, EntryRepository $entries): RedirectResponse
    {
        $pageId = $screens->assignedId($organisation, 'news');

        if ($pageId !== null && $entries->findOrigin($organisation, Collections::PAGES, $pageId) !== null) {
            return redirect()->route('organisations.pages.edit', [$organisation, $pageId]);
        }

        return redirect()->route('organisations.pages.index', $organisation);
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

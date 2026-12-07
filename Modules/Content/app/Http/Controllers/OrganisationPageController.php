<?php

namespace Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InertiaUI\Modal\Modal;
use Modules\Content\Collections\Collections;
use Modules\Content\Data\EntryAbilitiesData;
use Modules\Content\Entries\EntryEditor;
use Modules\Content\Entries\EntryReferences;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Enums\RevisionAction;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\ListableCatalog;
use Modules\Content\Fields\SearchableCatalog;
use Modules\Content\Http\Requests\AssignScreenRequest;
use Modules\Content\Http\Requests\PageActionRequest;
use Modules\Content\Http\Requests\SavePageRequest;
use Modules\Content\Http\Requests\StorePageRequest;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Screens\FixedScreens;
use Modules\Content\Sites\Sites;
use Modules\Management\Models\Organisation;

/**
 * The Pages tab of an organisation: its pages with their state per site, the page editor and
 * every action on a page (PagePolicy decides who may take which). A page is addressed by the id
 * of its origin and the site (`?site=en`, the origin's site without one). A save against an
 * older version is refused and reported as the `stale_entry` error, so the editor keeps what was
 * typed and offers to reload.
 *
 * @phpstan-import-type CompiledField from Fieldtype
 */
class OrganisationPageController extends Controller
{
    public const string STALE_MESSAGE = 'Diese Seite wurde inzwischen geändert – bitte neu laden.';

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly EntryRevisions $revisions,
        private readonly FixedScreens $screens,
        private readonly Sites $sites,
    ) {}

    public function index(Request $request, Organisation $organisation): Response
    {
        $assignments = $this->screens->assignments($organisation);
        $origins = Entry::query()
            ->ownedBy($organisation)
            ->where('collection', Collections::PAGES)
            ->whereNull('origin_id')
            ->with('localizations')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->each(fn (Entry $origin): Entry => $origin->setRelation('organisation', $organisation));
        $workingCopies = Revision::query()
            ->where('action', RevisionAction::Working)
            ->whereIn('key', $origins->flatMap(fn (Entry $origin): array => $this->family($origin)->map(fn (Entry $entry): string => $this->revisions->key($entry))->all()))
            ->pluck('key')
            ->flip();

        return Inertia::render('organisations/pages/index', [
            'pages' => $origins->map(fn (Entry $origin): array => [
                'id' => $origin->id,
                'title' => (string) ($origin->data['title'] ?? $origin->slug ?? $origin->id),
                'slug' => $origin->slug,
                'version' => $origin->version,
                'updatedAt' => $origin->updated_at?->toIso8601String(),
                'sites' => $this->family($origin)->map(fn (Entry $entry): array => [
                    'handle' => $entry->site,
                    'name' => $this->sites->get($entry->site)->name,
                    'status' => match (true) {
                        ! $entry->published => 'draft',
                        $workingCopies->has($this->revisions->key($entry)) => 'changed',
                        default => 'published',
                    },
                ])->values()->all(),
                'screens' => array_values(array_map(fn (string $screen): string => $this->screens->label($screen), array_keys($assignments, $origin->id, true))),
                'can' => ['delete' => $request->user()->can('delete', $origin)],
            ])->all(),
            'screens' => array_map(fn (string $screen): array => [
                'handle' => $screen,
                'label' => $this->screens->label($screen),
                'pageId' => $assignments[$screen],
                'version' => $this->screens->version($organisation, $screen),
            ], $this->screens->handles()),
            'can' => [
                'create' => $request->user()->can('create', [Entry::class, $organisation]),
                'assignScreens' => $request->user()->can('assignScreens', [Entry::class, $organisation]),
            ],
        ]);
    }

    public function create(Organisation $organisation): Response
    {
        Gate::authorize('create', [Entry::class, $organisation]);

        return Inertia::render('organisations/pages/create');
    }

    public function store(StorePageRequest $request, Organisation $organisation): RedirectResponse
    {
        $values = ['title' => $request->validated('title')];
        $slug = $request->validated('slug');

        if (is_string($slug) && $slug !== '') {
            $values[EntryRepository::SLUG] = $slug;
        }

        $page = $this->entries->create($organisation, Collections::PAGES, $values, createdBy: $request->user()->id);

        Inertia::flash('success', 'Die Seite wurde angelegt.');

        return redirect()->route('organisations.pages.edit', [$organisation, $page->id]);
    }

    public function edit(Request $request, Organisation $organisation, string $page, EntryEditor $editor): Response
    {
        $entry = $this->page($organisation, $page, $request->query('site'));
        Gate::authorize('view', $entry);
        $user = $request->user();
        $blueprint = $this->entries->blueprint($entry);
        $site = $this->sites->get($entry->site);
        $context = $this->entries->context($organisation, $entry->site);

        return Inertia::render('organisations/pages/edit', [
            'entry' => $editor->data($entry, new EntryAbilitiesData(
                save: $user->can('update', $entry),
                publish: $user->can('publish', $entry),
                delete: $user->can('delete', $entry),
            )),
            'history' => $this->revisions->history($entry)->load('author')->map(fn (Revision $revision): array => [
                'id' => $revision->id,
                'action' => $revision->action->value,
                'message' => $revision->message,
                'author' => $revision->author?->name,
                'createdAt' => $revision->created_at?->toIso8601String(),
            ])->all(),
            'options' => collect($this->resources($blueprint->fields))
                ->mapWithKeys(fn (string $resource): array => [$resource => $context->catalog($resource)])
                ->filter(fn (mixed $catalog): bool => $catalog instanceof ListableCatalog)
                ->map(fn (ListableCatalog $catalog): array => $catalog->all($organisation, $site))
                ->all(),
            'screens' => array_map(fn (string $screen): string => $this->screens->label($screen), $this->screens->showing($organisation, $this->originOf($entry)->id)),
        ]);
    }

    public function update(SavePageRequest $request, Organisation $organisation, string $page): RedirectResponse
    {
        $entry = $this->page($organisation, $page, $request->validated('site'));
        Gate::authorize('update', $entry);

        return $this->guarded(fn () => $this->revisions->save($entry, $request->validated('values'), (int) $request->validated('version'), $request->user()), 'Die Seite wurde gespeichert.');
    }

    public function publish(PageActionRequest $request, Organisation $organisation, string $page): RedirectResponse
    {
        $entry = $this->page($organisation, $page, $request->validated('site'));
        Gate::authorize('publish', $entry);

        return $this->guarded(fn () => $this->revisions->publish($entry, (int) $request->validated('version'), $request->validated('message'), $request->user()), 'Die Seite wurde veröffentlicht.');
    }

    public function unpublish(PageActionRequest $request, Organisation $organisation, string $page): RedirectResponse
    {
        $entry = $this->page($organisation, $page, $request->validated('site'));
        Gate::authorize('publish', $entry);

        return $this->guarded(fn () => $this->revisions->unpublish($entry, (int) $request->validated('version'), $request->validated('message'), $request->user()), 'Die Seite wurde zurückgezogen.');
    }

    public function storeRevision(PageActionRequest $request, Organisation $organisation, string $page): RedirectResponse
    {
        $entry = $this->page($organisation, $page, $request->validated('site'));
        Gate::authorize('update', $entry);

        return $this->guarded(fn () => $this->revisions->createRevision($entry, (int) $request->validated('version'), $request->validated('message'), $request->user()), 'Die Version wurde gesichert.');
    }

    /**
     * A revision of the page in the site, as the editor shows it, read-only.
     */
    public function showRevision(Request $request, Organisation $organisation, string $page, int $revision, EntryEditor $editor): JsonResponse|Modal
    {
        $entry = $this->page($organisation, $page, $request->query('site'));
        Gate::authorize('view', $entry);
        $stored = $this->storedRevision($entry, $revision);
        $preview = $editor->revision($entry, $stored);

        if ($request->wantsJson()) {
            return new JsonResponse(['data' => $preview]);
        }

        $site = $this->sites->get($entry->site);
        $context = $this->entries->context($organisation, $entry->site);

        return Inertia::modal('organisations/pages/revision', [
            'entry' => $preview,
            'revision' => [
                'id' => $stored->id,
                'action' => $stored->action->value,
                'message' => $stored->message,
                'author' => $stored->author?->name,
                'createdAt' => $stored->created_at?->toIso8601String(),
            ],
            'organisation' => $organisation->slug,
            'canRestore' => $request->user()->can('publish', $entry),
            'options' => collect($this->resources($this->entries->blueprint($entry)->fields))
                ->mapWithKeys(fn (string $resource): array => [$resource => $context->catalog($resource)])
                ->filter(fn (mixed $catalog): bool => $catalog instanceof ListableCatalog)
                ->map(fn (ListableCatalog $catalog): array => $catalog->all($organisation, $site))
                ->all(),
        ])->baseRoute('organisations.pages.edit', [$organisation, $page, 'site' => $entry->isLocalization() ? $entry->site : null]);
    }

    public function restore(PageActionRequest $request, Organisation $organisation, string $page, int $revision): RedirectResponse
    {
        $entry = $this->page($organisation, $page, $request->validated('site'));
        Gate::authorize('publish', $entry);
        $stored = $this->storedRevision($entry, $revision);

        try {
            $this->revisions->restore($entry, $stored, (int) $request->validated('version'), $request->user());
        } catch (StaleEntry) {
            return back()->withErrors([StaleEntry::CODE => self::STALE_MESSAGE]);
        }

        Inertia::flash('success', 'Die Version wurde wiederhergestellt.');

        return back()->closeModal(all: true);
    }

    public function discard(PageActionRequest $request, Organisation $organisation, string $page): RedirectResponse
    {
        $entry = $this->page($organisation, $page, $request->validated('site'));
        Gate::authorize('update', $entry);

        return $this->guarded(fn () => $this->revisions->discardWorkingCopy($entry, (int) $request->validated('version')), 'Die Änderungen wurden verworfen.');
    }

    public function destroy(PageActionRequest $request, Organisation $organisation, string $page, EntryReferences $references): RedirectResponse
    {
        $origin = $this->page($organisation, $page, null);
        Gate::authorize('delete', $origin);

        if ($references->isReferenced($origin)) {
            return back()->withErrors(['page' => 'Die Seite wird noch verwendet – von einem Bildschirm der Apps oder einer anderen Seite. Entferne zuerst diese Verweise.']);
        }

        try {
            $this->entries->delete($origin, (int) $request->validated('version'));
        } catch (StaleEntry) {
            return back()->withErrors([StaleEntry::CODE => self::STALE_MESSAGE]);
        }

        Inertia::flash('success', 'Die Seite wurde gelöscht.');

        return redirect()->route('organisations.pages.index', $organisation);
    }

    public function assignScreen(AssignScreenRequest $request, Organisation $organisation): RedirectResponse
    {
        $page = $request->validated('page');

        if (is_string($page) && $this->entries->findOrigin($organisation, Collections::PAGES, $page) === null) {
            return back()->withErrors(['page' => 'Wähle eine Seite dieser Organisation.']);
        }

        try {
            $this->screens->assign($organisation, $request->validated('screen'), $page, (int) $request->validated('version'));
        } catch (StaleEntry) {
            return back()->withErrors([StaleEntry::CODE => 'Die Zuordnung wurde inzwischen geändert – bitte neu laden.']);
        }

        Inertia::flash('success', $page === null ? 'Der Bildschirm zeigt keine Seite mehr.' : 'Der Bildschirm zeigt jetzt diese Seite.');

        return back();
    }

    /**
     * The organisation's posts matching `q`, for the editor's post picker.
     */
    public function searchPosts(Request $request, Organisation $organisation): JsonResponse
    {
        $catalog = $this->entries->context($organisation, $this->sites->default()->handle)->catalog('posts');
        abort_unless($catalog instanceof SearchableCatalog, 404);
        $site = $this->sites->has((string) $request->query('site')) ? $this->sites->get((string) $request->query('site')) : $this->sites->default();

        return new JsonResponse(['data' => $catalog->search($organisation, mb_substr($request->string('q')->toString(), 0, 100), $site)]);
    }

    /**
     * A revision of the entry; the working copy is not one.
     */
    private function storedRevision(Entry $entry, int $id): Revision
    {
        return Revision::query()->where('key', $this->revisions->key($entry))->where('action', '!=', RevisionAction::Working)->findOrFail($id);
    }

    /**
     * The page in the site: its origin, or the origin's localization there.
     */
    private function page(Organisation $organisation, string $id, mixed $site): Entry
    {
        $origin = $this->entries->findOrigin($organisation, Collections::PAGES, $id) ?? abort(404);

        if (! is_string($site) || $site === '' || $site === $origin->site) {
            return $origin;
        }

        $localization = $this->entries->localization($origin, $site);
        abort_if($localization === null, 404);
        $localization->setRelation('organisation', $organisation);
        $localization->setRelation('origin', $origin);

        return $localization;
    }

    /**
     * The origin and its localizations.
     *
     * @return Collection<int, Entry>
     */
    private function family(Entry $origin): Collection
    {
        return collect([$origin, ...$origin->localizations]);
    }

    private function originOf(Entry $entry): Entry
    {
        return $entry->isLocalization() ? $entry->origin : $entry;
    }

    /**
     * Runs an action, reporting a stale version as the `stale_entry` error; validation errors
     * go back keyed by path, as usual.
     */
    private function guarded(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (StaleEntry) {
            return back()->withErrors([StaleEntry::CODE => self::STALE_MESSAGE]);
        }

        Inertia::flash('success', $success);

        return back();
    }

    /**
     * The resources the fields pick from (entries and link fields), replicator sets included.
     *
     * @param  array<string, CompiledField>  $fields
     * @return list<string>
     */
    private function resources(array $fields): array
    {
        $resources = [];

        foreach ($fields as $field) {
            if (in_array($field['type'], ['entries', 'link'], true)) {
                $resources = [...$resources, ...$field['config']['collections']];
            }

            foreach ($field['config']['sets'] ?? [] as $set) {
                $resources = [...$resources, ...$this->resources($set['fields'])];
            }
        }

        return array_values(array_unique($resources));
    }
}

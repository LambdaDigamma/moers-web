<?php

namespace Modules\Management\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Inertia\ResponseFactory;
use Modules\Events\Data\Event as EventResource;
use Modules\Events\Models\Event;
use Modules\Management\Actions\ListMemberOrganisations;
use Modules\Management\Data\CreateOrganisationProps;
use Modules\Management\Data\StoreOrganisationRequest;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Spatie\LaravelData\PaginatedDataCollection;

class OrganisationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['index', 'show']);
    }

    /**
     * The directory of listed organisations, with the viewer's own organisations first. Platform
     * admins also find unlisted ones here.
     */
    public function index(Request $request, ListMemberOrganisations $listMemberOrganisations): Response
    {
        $filters = [
            'search' => trim($request->string('search')->toString()),
        ];
        $user = $request->user();

        $organisations = Organisation::query()
            ->when(! ($user?->isAdmin() ?? false), fn ($query) => $query->listed())
            ->filter($filters)
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $data = \Modules\Management\Data\Organisation::collect($organisations, PaginatedDataCollection::class);

        return inertia('organisations/index', [
            'organisations' => $data,
            'filters' => $filters,
            'memberOrganisations' => $user === null ? [] : $listMemberOrganisations->handle($user)->all(),
            'canCreate' => $user?->can('create', Organisation::class) ?? false,
        ]);
    }

    public function create(): Response|ResponseFactory
    {
        $this->authorize('create', Organisation::class);

        $props = new CreateOrganisationProps(
            host: parse_url(config('app.url'), PHP_URL_HOST)
        );

        return inertia('organisations/create-organisation', $props);
    }

    /**
     * The creating platform admin does not become a member; they invite the
     * first owner from the members page this redirects to.
     */
    public function store(StoreOrganisationRequest $request): RedirectResponse
    {
        $this->authorize('create', Organisation::class);

        $organisation = Organisation::create([
            'name' => $request->name,
            'slug' => $request->slug,
            'description' => '',
        ]);

        return redirect()->route('organisations.members.index', $organisation);
    }

    /**
     * The overview tab: the organisation's description and contact details, its next public
     * events and its latest published posts.
     */
    public function show(Organisation $organisation): Response
    {
        $upcomingEvents = Event::query()
            ->with(['media', 'place', 'organisation.media'])
            ->where('organisation_id', $organisation->id)
            ->whereNull('parent_event_id')
            ->where(fn ($query) => $query->activeOrUpcoming())
            ->chronological()
            ->limit(3)
            ->get()
            ->map(fn (Event $event) => EventResource::fromModel($event));

        $latestPosts = Post::query()
            ->ownedBy($organisation)
            ->with(['feeds', 'media'])
            ->orderByDesc('published_at')
            ->limit(3)
            ->get()
            ->map(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'summary' => $post->summary,
                'published_at' => $post->published_at?->toIso8601String(),
                'external_href' => $post->external_href,
                'source_name' => $post->feeds->map(fn (Feed $feed) => $feed->name)->filter()->first(),
                'header_image_url' => $post->getFirstMediaUrl(Post::HEADER_COLLECTION) ?: null,
            ]);

        return inertia('organisations/show-organisation', [
            'organisation' => \Modules\Management\Data\Organisation::from($organisation),
            'contact' => $organisation->only(['email', 'phone', 'website_url', 'street', 'postcode', 'city']),
            'upcomingEvents' => $upcomingEvents,
            'latestPosts' => $latestPosts,
        ]);
    }

    /**
     * Organisations are edited in their settings tab; this keeps the old links working.
     */
    public function edit(Organisation $organisation): RedirectResponse
    {
        $this->authorize('update', $organisation);

        return redirect()->route('organisations.settings.edit', $organisation);
    }
}

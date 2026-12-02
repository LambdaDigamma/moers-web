<?php

namespace Modules\Management\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Inertia\ResponseFactory;
use Modules\Management\Data\CreateOrganisationProps;
use Modules\Management\Data\ShowOrganisationProps;
use Modules\Management\Data\StoreOrganisationRequest;
use Modules\Management\Models\Organisation;
use Spatie\LaravelData\PaginatedDataCollection;

class OrganisationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $filters = [
            'search' => trim($request->string('search')->toString()),
        ];

        $organisations = Organisation::query()
            ->listed()
            ->filter($filters)
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $data = \Modules\Management\Data\Organisation::collect($organisations, PaginatedDataCollection::class);

        return inertia('organisations/index', [
            'organisations' => $data,
            'filters' => $filters,
            'canCreate' => auth()->user()?->can('create', Organisation::class) ?? false,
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

        return redirect()->route('cms.members.index', $organisation);
    }

    public function show(Organisation $organisation)
    {
        $props = new ShowOrganisationProps(
            organisation: \Modules\Management\Data\Organisation::from($organisation),
            canEdit: auth()->user()?->can('update', $organisation) ?? false,
            canCreateEvents: auth()->user()?->can('createEvents', $organisation) ?? false,
        );

        return inertia('organisations/show-organisation', $props);
    }

    /**
     * Organisations are edited in the CMS now; this keeps the old links working.
     */
    public function edit(Organisation $organisation): RedirectResponse
    {
        $this->authorize('update', $organisation);

        return redirect()->route('cms.settings.edit', $organisation);
    }
}

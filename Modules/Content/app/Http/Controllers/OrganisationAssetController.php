<?php

namespace Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use InertiaUI\Modal\Modal;
use Modules\Content\Assets\AssetContainers;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Data\AssetData;
use Modules\Content\Http\Requests\ReplaceAssetRequest;
use Modules\Content\Http\Requests\StoreAssetRequest;
use Modules\Content\Http\Requests\UpdateAssetRequest;
use Modules\Content\Models\Asset;
use Modules\Management\Models\Organisation;

/**
 * The image picker of the content editor: lists, uploads, replaces, describes and deletes the
 * assets of an organisation's container. Answers with JSON; an asset or container of another
 * organisation does not exist here.
 */
class OrganisationAssetController extends Controller
{
    public function __construct(
        private readonly AssetRepository $assets,
        private readonly AssetContainers $containers,
    ) {}

    public function index(Request $request, Organisation $organisation, string $container): JsonResponse
    {
        $this->assertContainer($container);
        $page = $this->assets->paginate($organisation, $container, $request->string('search')->toString(), 30);

        return new JsonResponse([
            'data' => $page->getCollection()->map(fn (Asset $asset): AssetData => AssetData::fromAsset($asset, $this->assets))->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(StoreAssetRequest $request, Organisation $organisation, string $container): JsonResponse
    {
        $this->assertContainer($container);
        $asset = $this->assets->upload($organisation, $container, $request->file('file'), $request->presentValues(['alt', 'credits']));

        return new JsonResponse(AssetData::fromAsset($asset, $this->assets), 201);
    }

    public function replace(ReplaceAssetRequest $request, Organisation $organisation, string $container, int $asset): JsonResponse
    {
        $replaced = $this->assets->replace($this->ownAsset($organisation, $container, $asset), $request->file('file'));

        return new JsonResponse(AssetData::fromAsset($replaced, $this->assets));
    }

    public function edit(Organisation $organisation, string $container, int $asset): Modal
    {
        Gate::authorize('createContent', $organisation);

        return Inertia::modal('organisations/assets/edit', [
            'asset' => AssetData::fromAsset($this->ownAsset($organisation, $container, $asset), $this->assets),
            'organisation' => $organisation->slug,
            'container' => $container,
        ])->baseRoute('organisations.pages.index', $organisation);
    }

    public function update(UpdateAssetRequest $request, Organisation $organisation, string $container, int $asset): JsonResponse
    {
        $updated = $this->assets->updateData($this->ownAsset($organisation, $container, $asset), $request->presentValues(['alt', 'credits', 'focus']));

        return new JsonResponse(AssetData::fromAsset($updated, $this->assets));
    }

    public function destroy(Organisation $organisation, string $container, int $asset): Response
    {
        $this->assets->delete($this->ownAsset($organisation, $container, $asset));

        return response()->noContent();
    }

    private function ownAsset(Organisation $organisation, string $container, int $id): Asset
    {
        $this->assertContainer($container);

        return Asset::query()->ownedBy($organisation)->where('container', $container)->findOrFail($id);
    }

    private function assertContainer(string $container): void
    {
        abort_unless($this->containers->exists($container), 404);
    }
}

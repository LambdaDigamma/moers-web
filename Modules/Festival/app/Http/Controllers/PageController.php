<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Entry;
use Modules\Content\Screens\FixedScreens;
use Modules\Content\Sites\Sites;
use Modules\Festival\Http\Resources\PageResource;
use Modules\Management\Models\Organisation;
use Modules\News\Pages\PageResolver;
use OpenApi\Attributes as OA;

/**
 * The festival organisation's published pages, in the site of the app's language and else in
 * German. Which page and which versions are served is looked up on every request, so a publish
 * shows at once; the blocks are cached per version, as their feeds change on their own.
 */
class PageController extends Controller
{
    public const string COLLECTION = 'pages';

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly PageResolver $resolver,
        private readonly Sites $sites,
    ) {}

    #[OA\Get(
        path: '/v2/festival/screens/news',
        operationId: 'festival.v2.screens.news',
        summary: 'The news tab: the page the editors show there.',
        description: 'Answers 404 while no published page is shown on the news tab.',
        tags: ['Pages'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Page'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function news(FixedScreens $screens): JsonResponse
    {
        return $this->page($screens->assignedId(Organisation::festival(), 'news'));
    }

    #[OA\Get(
        path: '/v2/festival/pages/{page}',
        operationId: 'festival.v2.pages.show',
        summary: 'A published page, such as one a banner leads to.',
        tags: ['Pages'],
        parameters: [new OA\PathParameter(name: 'page', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Page'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(string $page): JsonResponse
    {
        return $this->page($page);
    }

    private function page(?string $id): JsonResponse
    {
        $organisation = Organisation::festival();
        $origin = $id === null ? null : $this->entries->findById($organisation, $id);

        if ($origin === null || $origin->isLocalization() || $origin->collection !== self::COLLECTION) {
            abort(404);
        }

        $origin->setRelation('organisation', $organisation);
        $site = $this->sites->fromLanguage(app()->getLocale())->handle;
        $page = $this->entries->forSite($origin, $site, publishedOnly: true) ?? abort(404);
        $page->setRelation('organisation', $organisation);

        $payload = Cache::remember(
            "festival.v2.pages.{$origin->getKey()}.{$site}.{$this->version($page)}",
            (int) config('festival.news.cache_seconds'),
            fn (): array => (new PageResource(
                $origin,
                (string) ($this->entries->values($page)['title'] ?? ''),
                $this->resolver->blocks($page),
            ))->response()->getData(true),
        );

        return response()->json($payload);
    }

    /**
     * The versions of the served entry and of every origin it inherits from: a page in English
     * changes when its German origin is published.
     */
    private function version(Entry $page): string
    {
        return collect($this->entries->chain($page))
            ->map(fn (Entry $entry): string => $entry->site.$entry->version)
            ->implode('-');
    }
}

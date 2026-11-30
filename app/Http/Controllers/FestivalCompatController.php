<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Services\FestivalCompatSerializer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Events\Models\Event;
use Modules\Events\Models\LivestreamSchedule;
use Modules\Locations\Models\Location;
use Modules\News\Http\Resources\Feed as FeedResource;
use Modules\News\Http\Resources\PostCollection;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

class FestivalCompatController extends Controller
{
    public function __construct(
        private readonly FestivalCompatSerializer $serializer
    ) {}

    #[OA\Get(
        path: '/v1/festival/events',
        operationId: 'festival.v1.events.index',
        summary: 'The events of the current festival, chronologically.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\QueryParameter(name: 'page', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalEvent')), new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'), new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function eventsIndex(): JsonResponse
    {
        $events = $this->festivalEventsQuery()
            ->with(['place.media', 'media'])
            ->paginate(config('festival.pagination.events'));

        return $this->paginatedResponse(
            $events,
            fn (Event $event) => $this->serializer->event($event)
        );
    }

    #[OA\Get(
        path: '/v1/festival/events/{id}',
        operationId: 'festival.v1.events.show',
        summary: 'An event of the current festival, with its page and place.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalEvent')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function eventsShow(int $id): JsonResponse
    {
        $event = $this->festivalEventsQuery()
            ->with(['page.blocks.children', 'place.media', 'media'])
            ->findOrFail($id);

        return response()->json([
            'data' => $this->serializer->event($event),
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/content',
        operationId: 'festival.v1.content',
        summary: 'The events of the current festival with their pages, for offline use.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\QueryParameter(name: 'page', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalEvent')), new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'), new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function festivalContent(): JsonResponse
    {
        $events = $this->festivalEventsQuery()
            ->with(['page.blocks.children', 'place.media', 'media'])
            ->paginate(config('festival.pagination.content'));

        return $this->paginatedResponse(
            $events,
            fn (Event $event) => $this->serializer->event($event)
        );
    }

    #[OA\Get(
        path: '/v1/festival/events/{id}/page',
        operationId: 'festival.v1.event.page.show',
        summary: 'The detail page of an event: header image, event, page and place.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalEventPage')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function festivalEventShow(int $id): JsonResponse
    {
        $event = $this->festivalEventsQuery()
            ->with(['page.blocks.children', 'place.media', 'media'])
            ->findOrFail($id);

        $eventPayload = $this->serializer->event($event);
        unset($eventPayload['page'], $eventPayload['place']);

        return response()->json([
            'data' => [
                'header' => $this->serializer->headerForEvent($event),
                'event' => $eventPayload,
                'page' => $event->page ? $this->serializer->page($event->page) : null,
                'place' => $event->place ? $this->serializer->place($event->place) : null,
            ],
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/locations',
        operationId: 'festival.v1.locations.index',
        summary: 'The venues of the current festival with their events.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPlace'))])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function locationsIndex(): JsonResponse
    {
        $locations = $this->festivalLocationsQuery()
            ->with([
                'media',
                'events' => fn (Relation $query) => $this->applyCurrentFestivalConstraint($query)
                    ->with(['media', 'place.media'])
                    ->chronological(),
            ])
            ->get()
            ->map(fn (Location $location) => $this->serializer->place($location))
            ->values();

        return response()->json([
            'data' => $locations,
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/locations/{id}',
        operationId: 'festival.v1.locations.show',
        summary: 'A venue of the current festival with its events.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalPlace')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function locationsShow(int $id): JsonResponse
    {
        $location = $this->festivalLocationsQuery()
            ->whereKey($id)
            ->with([
                'media',
                'events' => fn (Relation $query) => $this->applyCurrentFestivalConstraint($query)
                    ->with(['media', 'place.media'])
                    ->chronological(),
            ])
            ->firstOrFail();

        return response()->json([
            'data' => $this->serializer->place($location),
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/map/venues',
        operationId: 'festival.v1.map.venues.index',
        summary: 'The venues with active or upcoming events, for the map.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPlace'))])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function mapVenuesIndex(): JsonResponse
    {
        $locations = Location::query()
            ->whereHas('events', fn (Builder $query) => $this->applyCurrentFestivalConstraint($query)->activeOrUpcoming())
            ->with('media')
            ->orderBy('id')
            ->get()
            ->map(fn (Location $location) => $this->serializer->place($location))
            ->values();

        return response()->json([
            'data' => $locations,
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/map/venues/{id}',
        operationId: 'festival.v1.map.venues.show',
        summary: 'A map venue with its active and upcoming events.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalPlace')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function mapVenuesShow(int $id): JsonResponse
    {
        $location = Location::query()
            ->whereKey($id)
            ->whereHas('events', fn (Builder $query) => $this->applyCurrentFestivalConstraint($query)->activeOrUpcoming())
            ->with([
                'media',
                'events' => fn (Relation $query) => $this->applyCurrentFestivalConstraint($query)
                    ->activeOrUpcoming()
                    ->with(['media', 'place.media'])
                    ->chronological(),
            ])
            ->firstOrFail();

        return response()->json([
            'data' => $this->serializer->place($location),
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/pages/{id}',
        operationId: 'festival.v1.pages.show',
        summary: 'A content page with its blocks.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalPage')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function pageShow(int $id): JsonResponse
    {
        $page = Page::query()
            ->with(['blocks.children', 'media'])
            ->findOrFail($id);

        return response()->json([
            'data' => $page,
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/news',
        operationId: 'festival.v1.news.index',
        summary: 'The festival news posts, newest first.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\QueryParameter(name: 'page[number]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)), new OA\QueryParameter(name: 'page[size]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPost')), new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'), new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function newsIndex(): JsonResponse
    {
        $posts = $this->festivalNewsPostsQuery()
            ->with(['media'])
            ->newestFirst()
            ->jsonPaginate($this->feedPostsPerPage());

        return $this->paginatedResponse(
            $posts,
            fn (Post $post) => $post->toArray()
        );
    }

    #[OA\Get(
        path: '/v1/festival/feeds/{id}',
        operationId: 'festival.v1.feeds.show',
        summary: 'A feed with a page of its posts.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', description: 'The feed id or identifier.', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalFeed')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function feedShow(string|int $id): FeedResource
    {
        return new FeedResource(
            Feed::query()
                ->byIdOrIdentifier($id)
                ->with([
                    'posts' => fn ($query) => $query
                        ->with(['media'])
                        ->reorder()
                        ->newestFirst()
                        ->orderByPivot('order')
                        ->jsonPaginate($this->feedPostsPerPage()),
                ])->firstOrFail()
        );
    }

    #[OA\Get(
        path: '/v1/festival/feeds/{id}/posts',
        operationId: 'festival.v1.feeds.posts.index',
        summary: 'The posts of a feed, newest first.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', description: 'The feed id or identifier.', required: true, schema: new OA\Schema(type: 'string')),
            new OA\QueryParameter(name: 'page[number]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)), new OA\QueryParameter(name: 'page[size]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPost')), new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'), new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function feedPostsIndex(string|int $id): PostCollection
    {
        return new PostCollection(
            Feed::query()
                ->byIdOrIdentifier($id)
                ->firstOrFail()
                ->posts()
                ->with(['media'])
                ->reorder()
                ->newestFirst()
                ->orderByPivot('order')
                ->jsonPaginate(config('festival.pagination.feed_posts'))
        );
    }

    #[OA\Get(
        path: '/v1/festival/posts/{id}',
        operationId: 'festival.v1.posts.show',
        summary: 'A published post.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FestivalPost')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function postShow(int $id): JsonResponse
    {
        $post = Post::query()
            ->whereKey($id)
            ->with(['media'])
            ->firstOrFail();

        if (! $post->isPublished()) {
            return response()->json(['data' => null], 404);
        }

        return response()->json([
            'data' => $post,
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/update/app/ios',
        operationId: 'festival.v1.update.app.ios',
        summary: 'Whether the iOS app must be updated.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/IosAppUpdate')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function iosAppUpdate(): JsonResponse
    {
        return response()->json([
            'data' => [
                'force_update' => (bool) config('festival.ios_app_update.force_update', false),
                'enable_closing' => (bool) config('festival.ios_app_update.enable_closing', false),
            ],
        ]);
    }

    #[OA\Get(
        path: '/v1/festival/stream',
        operationId: 'festival.v1.stream.index',
        summary: 'The current or next livestream and its events.',
        tags: ['Festival'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(ref: '#/components/schemas/FestivalStream')),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function streamIndex(): JsonResponse
    {
        $schedule = LivestreamSchedule::query()
            ->with([
                'events' => fn (Relation $query) => $this->applyCurrentFestivalConstraint($query)
                    ->with(['place.media', 'media'])
                    ->chronological(),
            ])
            ->where(function (Builder $query) {
                $query
                    ->where('end_date', '>=', now())
                    ->orWhere('start_date', '>=', now());
            })
            ->orderBy('start_date')
            ->first();

        $configuredStartDate = config('festival.stream.start_date');
        $startDate = $schedule?->start_date;

        if ($startDate === null && is_string($configuredStartDate) && $configuredStartDate !== '') {
            $startDate = Carbon::parse($configuredStartDate);
        }

        return response()->json([
            'start_date' => $startDate,
            'url' => config('festival.stream.url'),
            'failure_title' => config('festival.stream.failure_title'),
            'failure_description' => config('festival.stream.failure_description'),
            'events' => $schedule?->events
                ? $schedule->events->map(fn (Event $event) => $this->serializer->event($event))->values()->all()
                : [],
        ]);
    }

    private function festivalEventsQuery(): Builder
    {
        return $this->applyCurrentFestivalConstraint(Event::query())
            ->chronological();
    }

    private function festivalLocationsQuery(): Builder
    {
        return Location::query()
            ->whereHas('events', fn (Builder $query) => $this->applyCurrentFestivalConstraint($query))
            ->orderBy('id');
    }

    private function applyCurrentFestivalConstraint(Builder|Relation $query): Builder|Relation
    {
        return $query
            ->where('extras->collection', $this->currentCollection())
            ->whereNotNull('extras->external_id');
    }

    private function currentCollection(): string
    {
        return config('festival.current_collection');
    }

    private function feedPostsPerPage(): int
    {
        $sizeParameter = config('json-api-paginate.size_parameter');
        $paginationParameter = config('json-api-paginate.pagination_parameter');
        $defaultSize = config('festival.pagination.feed_posts');

        return (int) request()->input($paginationParameter.'.'.$sizeParameter, $defaultSize);
    }

    private function festivalNewsPostsQuery(): Builder
    {
        $identifiers = ['moers-festival-news', 'moers-festival-instagram'];
        $pageSlugPatterns = $this->festivalNewsPageSlugPatterns();

        return Post::query()
            ->where(function (Builder $query) use ($identifiers, $pageSlugPatterns) {
                $hasConstraint = false;

                if ($identifiers !== []) {
                    $hasConstraint = true;
                    $query->whereHas('feeds', fn (Builder $feedQuery) => $feedQuery->whereIn('identifier', $identifiers));
                }

                if ($pageSlugPatterns !== []) {
                    $method = $hasConstraint ? 'orWhereHas' : 'whereHas';

                    $query->{$method}('page', function (Builder $pageQuery) use ($pageSlugPatterns) {
                        $pageQuery->where(function (Builder $localizedSlugQuery) use ($pageSlugPatterns) {
                            foreach (['de', 'en'] as $locale) {
                                foreach ($pageSlugPatterns as $pattern) {
                                    $localizedSlugQuery->orWhere("slug->{$locale}", 'like', $pattern);
                                }
                            }
                        });
                    });

                    $hasConstraint = true;
                }

                if (! $hasConstraint) {
                    $query->whereRaw('1 = 0');
                }
            });
    }

    private function festivalNewsPageSlugPatterns(): array
    {
        $legacyCollection = $this->serializer->legacyCollectionName($this->currentCollection());

        if ($legacyCollection === null) {
            return [];
        }

        return collect(config('festival.news.page_slug_sections', []))
            ->filter(fn (mixed $section) => is_string($section) && $section !== '')
            ->flatMap(function (string $section) use ($legacyCollection) {
                $normalizedSection = trim($section, '/');

                return [
                    "/{$legacyCollection}/{$normalizedSection}/%",
                    "{$legacyCollection}/{$normalizedSection}/%",
                ];
            })
            ->unique()
            ->values()
            ->all();
    }

    private function paginatedResponse(LengthAwarePaginator $paginator, callable $map): JsonResponse
    {
        return response()->json([
            'data' => $paginator->getCollection()->map($map)->values()->all(),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'links' => method_exists($paginator, 'linkCollection') ? $paginator->linkCollection()->toArray() : [],
                'path' => $paginator->path(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}

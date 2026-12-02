<?php

namespace Modules\Events\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Modules\Events\Data\Event as EventData;
use Modules\Events\Models\Event;
use OpenApi\Attributes as OA;
use Spatie\LaravelData\PaginatedDataCollection;

class EventController extends Controller
{
    #[OA\Get(
        path: '/v1/events',
        operationId: 'api.v1.events.index',
        summary: 'Upcoming events, chronologically.',
        tags: ['Events'],
        parameters: [
            new OA\QueryParameter(name: 'page[number]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)), new OA\QueryParameter(name: 'page[size]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Event')), new OA\Property(property: 'links', type: 'array', items: new OA\Items(ref: '#/components/schemas/DataPaginationLink')), new OA\Property(property: 'meta', ref: '#/components/schemas/DataPaginationMeta')])),
        ],
    )]
    public function index(): PaginatedDataCollection
    {
        $events = Event::query()
            ->chronological()
            ->with(['media', 'place', 'organisation.media'])
            ->future()
            ->jsonPaginate();

        return EventData::collect(
            $events->through(fn (Event $event) => EventData::fromModel($event)),
            PaginatedDataCollection::class,
        );
    }

    #[OA\Get(
        path: '/v1/events/{event}',
        operationId: 'api.v1.events.show',
        summary: 'An event.',
        tags: ['Events'],
        parameters: [
            new OA\PathParameter(name: 'event', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/Event')),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(int $id): EventData
    {
        $event = Cache::remember('api.events.show.'.$id, 2 * 60, function () use ($id) {
            return Event::query()->with(['media', 'page', 'place', 'organisation.media'])->findOrFail($id);
        });

        return EventData::fromModel($event);
    }
}

<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Festival\FestivalEdition;
use Modules\Festival\Content\ContentBlocks;
use Modules\Festival\Http\Resources\EventResource;
use OpenApi\Attributes as OA;

class EventController extends Controller
{
    #[OA\Get(
        path: '/v2/festival/events',
        operationId: 'festival.v2.events.index',
        summary: 'All events of the current festival, chronologically, with their bodies.',
        tags: ['Events'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Event')),
            ])),
        ],
    )]
    public function index(): AnonymousResourceCollection
    {
        return EventResource::collection(
            FestivalEdition::current()->events()->with(['media', ...ContentBlocks::PAGE_RELATIONS])->chronological()->get()
        );
    }

    #[OA\Get(
        path: '/v2/festival/events/{event}',
        operationId: 'festival.v2.events.show',
        summary: 'An event of the current festival.',
        tags: ['Events'],
        parameters: [new OA\PathParameter(name: 'event', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Event'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(int $event): EventResource
    {
        return new EventResource(
            FestivalEdition::current()->events()->with(['media', ...ContentBlocks::PAGE_RELATIONS])->findOrFail($event)
        );
    }
}

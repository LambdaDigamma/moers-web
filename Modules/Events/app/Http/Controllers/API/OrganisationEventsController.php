<?php

namespace Modules\Events\Http\Controllers\API;

use Cache;
use Modules\Events\Http\Controllers\Controller;
use Modules\Events\Models\Event;
use Modules\Events\Resources\EventCollection;
use Modules\Management\Models\Organisation;
use OpenApi\Attributes as OA;

class OrganisationEventsController extends Controller
{
    #[OA\Get(
        path: '/v1/organisations/{organisation}/events',
        operationId: 'v1.organisations.events.index',
        summary: 'The top-level events of an organisation, chronologically.',
        tags: ['Events'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'organisation', description: 'The slug of the organisation.', required: true, schema: new OA\Schema(type: 'string')),
            new OA\QueryParameter(name: 'page', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/OrganisationEvent')), new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'), new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function index(Organisation $organisation)
    {
        $events = Cache::remember("api.organisations.{$organisation->id}.events.index", 2 * 60, function () use ($organisation) {
            return Event::query()
                ->where('organisation_id', $organisation->id)
                ->where('parent_event_id', null)
                ->with(['place'])
                ->chronological()
                ->paginate(500);
        });

        return new EventCollection(resource: $events);
    }

    public function show(Organisation $organisation, Event $event)
    {
        return [
            'event' => $event,
        ];
    }
}

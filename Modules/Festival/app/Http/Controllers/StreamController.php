<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Festival\FestivalEdition;
use App\Festival\FestivalLivestream;
use Modules\Festival\Http\Resources\StreamResource;
use OpenApi\Attributes as OA;

class StreamController extends Controller
{
    #[OA\Get(
        path: '/v2/festival/stream',
        operationId: 'festival.v2.stream.show',
        summary: 'The current or next livestream.',
        tags: ['Stream'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Stream'),
            ])),
        ],
    )]
    public function show(): StreamResource
    {
        $livestream = FestivalLivestream::currentOrNext();
        $schedule = $livestream->schedule;

        return new StreamResource(
            url: config('festival.stream.url') ?: null,
            startsAt: $livestream->startsAt(),
            eventIds: $schedule === null ? [] : FestivalEdition::current()->events()
                ->whereIn('id', $schedule->events()->select('events.id'))
                ->chronological()
                ->pluck('id')
                ->all(),
        );
    }
}

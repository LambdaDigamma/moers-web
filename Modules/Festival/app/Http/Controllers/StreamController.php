<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Events\Models\LivestreamSchedule;
use App\Festival\FestivalEdition;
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
        $edition = FestivalEdition::current();
        $schedule = LivestreamSchedule::query()
            ->where(fn (Builder $query) => $query->where('end_date', '>=', now())->orWhere('start_date', '>=', now()))
            ->orderBy('start_date')
            ->first();
        $configuredStart = config('festival.stream.start_date');

        return new StreamResource(
            url: config('festival.stream.url') ?: null,
            startsAt: $schedule?->start_date ?? (is_string($configuredStart) && $configuredStart !== '' ? Carbon::parse($configuredStart) : null),
            eventIds: $schedule === null ? [] : $edition->events()
                ->whereIn('id', $schedule->events()->select('events.id'))
                ->chronological()
                ->pluck('id')
                ->all(),
        );
    }
}

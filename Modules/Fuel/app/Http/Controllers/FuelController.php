<?php

namespace Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fuel\Http\Requests\FuelHistoryRequest;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;
use Modules\Fuel\Services\FuelHistory;
use Modules\Fuel\Services\FuelPrices;
use Modules\Fuel\Services\MapToken;
use OpenApi\Attributes as OA;

class FuelController extends Controller
{
    public function __construct(
        private readonly FuelPrices $prices,
        private readonly FuelHistory $history,
    ) {}

    public function index(FuelHistoryRequest $request, MapToken $mapToken): Response
    {
        return Inertia::render('fuel/index', [
            'snapshot' => fn (): array => $this->prices->current(onDemand: ! $request->prefetch()),
            'tips' => fn (): ?array => $this->history->tips(),
            'initialGrade' => $request->validated('grade', 'e10'),
            'mapToken' => fn (): ?string => $mapToken->forWeb(),
        ]);
    }

    public function show(FuelHistoryRequest $request, string $station): Response
    {
        $snapshot = $this->prices->current(onDemand: false);
        $selected = collect($snapshot['stations'])->firstWhere('id', $station);
        if (! $selected && ! $snapshot['stations'] && ! $request->prefetch()) {
            $snapshot = $this->prices->current();
            $selected = collect($snapshot['stations'])->firstWhere('id', $station);
        }

        return Inertia::render('fuel/show', [
            'station' => $selected ?? FuelStation::query()->findOrFail($station)->except('last_seen_at'),
            'observedAt' => $selected ? $snapshot['observed_at'] : null,
            'stale' => $snapshot['stale'],
            'series' => fn (): array => $this->series($request, $station),
        ]);
    }

    #[OA\Get(
        path: '/v1/fuel',
        operationId: 'api.v1.fuel.index',
        summary: 'Latest fuel prices for the municipality of Moers. Only request when a user opens the city view.',
        tags: ['Fuel'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(
                required: ['data', 'source'],
                properties: [
                    new OA\Property(property: 'data', required: ['observed_at', 'stale', 'stations', 'averages', 'counts', 'unit', 'tips'], properties: [
                        new OA\Property(property: 'observed_at', description: 'Time of the last successful observation.', type: 'string', format: 'date-time', nullable: true),
                        new OA\Property(property: 'stale', type: 'boolean'),
                        new OA\Property(property: 'stations', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuelStation')),
                        new OA\Property(property: 'averages', required: FuelReading::GRADES, properties: [
                            new OA\Property(property: 'e5', type: 'integer', nullable: true),
                            new OA\Property(property: 'e10', type: 'integer', nullable: true),
                            new OA\Property(property: 'diesel', type: 'integer', nullable: true),
                        ], type: 'object'),
                        new OA\Property(property: 'counts', required: FuelReading::GRADES, properties: [
                            new OA\Property(property: 'e5', type: 'integer'),
                            new OA\Property(property: 'e10', type: 'integer'),
                            new OA\Property(property: 'diesel', type: 'integer'),
                        ], type: 'object'),
                        new OA\Property(property: 'unit', type: 'string', enum: ['milli_eur_per_litre']),
                        new OA\Property(property: 'tips', required: ['from', 'to', 'grades', 'archived'], properties: [
                            new OA\Property(property: 'from', type: 'string', format: 'date'),
                            new OA\Property(property: 'to', type: 'string', format: 'date'),
                            new OA\Property(property: 'archived', type: 'boolean'),
                            new OA\Property(property: 'grades', required: FuelReading::GRADES, properties: [
                                new OA\Property(property: 'e5', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuelHour')),
                                new OA\Property(property: 'e10', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuelHour')),
                                new OA\Property(property: 'diesel', type: 'array', items: new OA\Items(ref: '#/components/schemas/FuelHour')),
                            ], type: 'object'),
                        ], type: 'object', nullable: true),
                    ], type: 'object'),
                    new OA\Property(property: 'source', ref: '#/components/schemas/FuelSource'),
                ],
            )),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function prices(Request $request): JsonResponse
    {
        abort_unless(config('services.tankerkoenig.mobile_api'), 404);

        $tips = $this->history->tips();

        return response()->json([
            'data' => [
                ...$this->prices->current(onDemand: ! $request->prefetch()),
                'tips' => $tips,
                'unit' => 'milli_eur_per_litre',
            ],
            'source' => $this->source($tips['archived'] ?? false),
        ]);
    }

    #[OA\Get(
        path: '/v1/fuel/{station}/history',
        operationId: 'api.v1.fuel.history',
        summary: 'Observations or time-weighted averages for a station and grade.',
        tags: ['Fuel'],
        parameters: [
            new OA\PathParameter(name: 'station', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\QueryParameter(name: 'grade', schema: new OA\Schema(type: 'string', default: 'e10', enum: FuelReading::GRADES)),
            new OA\QueryParameter(name: 'period', schema: new OA\Schema(type: 'string', default: '24h', enum: FuelHistory::PERIODS)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data', 'source'], properties: [
                new OA\Property(property: 'data', required: ['grade', 'period', 'resolution', 'from', 'to', 'archived', 'points', 'unit'], properties: [
                    new OA\Property(property: 'grade', type: 'string', enum: FuelReading::GRADES),
                    new OA\Property(property: 'period', type: 'string', enum: FuelHistory::PERIODS),
                    new OA\Property(property: 'resolution', type: 'string', enum: ['sample', 'hour', 'day', 'month']),
                    new OA\Property(property: 'from', type: 'string', format: 'date-time', nullable: true),
                    new OA\Property(property: 'to', type: 'string', format: 'date-time', nullable: true),
                    new OA\Property(property: 'archived', type: 'boolean'),
                    new OA\Property(property: 'points', type: 'array', items: new OA\Items(required: ['at', 'price', 'gap_before'], properties: [
                        new OA\Property(property: 'at', description: 'Start of the observation or local calendar bucket, in Unix seconds.', type: 'integer'),
                        new OA\Property(property: 'price', type: 'integer', minimum: 1),
                        new OA\Property(property: 'gap_before', description: 'If true, leave a gap before this point.', type: 'boolean'),
                    ], type: 'object')),
                    new OA\Property(property: 'unit', type: 'string', enum: ['milli_eur_per_litre']),
                ], type: 'object'),
                new OA\Property(property: 'source', ref: '#/components/schemas/FuelSource'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationFailed', response: 422),
        ],
    )]
    public function history(FuelHistoryRequest $request, string $station): JsonResponse
    {
        abort_unless(config('services.tankerkoenig.mobile_api'), 404);

        $known = FuelStation::query()->whereKey($station)->exists()
            || collect($this->prices->current(onDemand: false)['stations'])->contains('id', $station);
        abort_unless($known, 404);
        $series = $this->series($request, $station);

        return response()->json([
            'data' => $series + ['unit' => 'milli_eur_per_litre'],
            'source' => $this->source($series['archived']),
        ]);
    }

    private function source(bool $archived): array
    {
        return [
            'name' => 'Tankerkönig',
            'url' => 'https://creativecommons.tankerkoenig.de/',
            'license' => $archived ? 'CC BY 4.0 / CC BY-NC-SA 4.0' : 'CC BY 4.0',
        ];
    }

    private function series(FuelHistoryRequest $request, string $station): array
    {
        return $this->history->series(
            station: $station,
            grade: $request->validated('grade', 'e10'),
            period: $request->validated('period', '24h'),
        );
    }
}

<?php

namespace Modules\Fuel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;
use RuntimeException;

class FuelPrices
{
    private const SNAPSHOT = 'fuel.current';

    private const PAUSED = 'fuel.access_paused';

    private const ATTEMPT = 'fuel.attempt';

    private const FAILED = 'fuel.failed';

    public function __construct(private readonly TankerkoenigClient $client) {}

    /**
     * @return array{observed_at: ?string, stale: bool, stations: list<array>, averages: array<string, ?int>, counts: array<string, int>}
     */
    public function current(bool $onDemand = true): array
    {
        $scheduled = config('services.tankerkoenig.scheduled');
        $snapshot = $scheduled ? $this->latestMeasurement() : Cache::get(self::SNAPSHOT);
        if (! $scheduled && $onDemand && (! $snapshot || $this->expired($snapshot))) {
            try {
                $snapshot = $this->fetch(persist: false);
            } catch (RuntimeException) {
                $snapshot = Cache::get(self::SNAPSHOT);
            }
        }

        $stations = $snapshot['stations'] ?? [];
        $averages = $counts = [];
        foreach (FuelReading::GRADES as $grade) {
            $values = array_column(array_filter($stations, fn (array $station): bool => $station['is_open'] && $station[$grade] !== null), $grade);
            $counts[$grade] = count($values);
            $averages[$grade] = $values === [] ? null : (int) round(array_sum($values) / count($values));
        }

        return [
            'observed_at' => $snapshot['observed_at'] ?? null,
            'stale' => ! $snapshot || $this->expired($snapshot) || Cache::has(self::FAILED),
            'stations' => array_values($stations),
            'averages' => $averages,
            'counts' => $counts,
        ];
    }

    public function resume(): void
    {
        Cache::forget(self::PAUSED);
    }

    public function refresh(): int
    {
        if (! config('services.tankerkoenig.scheduled')) {
            throw new RuntimeException('Die regelmäßige Erfassung ist deaktiviert.');
        }

        return count($this->fetch(persist: true)['stations']);
    }

    private function expired(array $snapshot): bool
    {
        return CarbonImmutable::parse($snapshot['observed_at'])->addMinutes(5)->lessThanOrEqualTo(now());
    }

    private function fetch(bool $persist): array
    {
        if (blank(config('services.tankerkoenig.key'))) {
            throw new RuntimeException('Der Tankerkönig-Schlüssel ist nicht konfiguriert.');
        }
        if (Cache::has(self::PAUSED)) {
            throw new RuntimeException('Die Abfragen sind nach einer Zugangssperre ausgesetzt.');
        }
        if (! Cache::add(self::ATTEMPT, true, 60)) {
            throw new RuntimeException('In der letzten Minute wurde bereits ein Abruf versucht.');
        }

        try {
            $stations = $this->client->stations();
        } catch (RuntimeException $exception) {
            Cache::put(self::FAILED, true, now()->addDay());
            if ($exception->getCode() === 403) {
                Cache::forever(self::PAUSED, true);
            }
            Log::warning('Spritpreise konnten nicht abgerufen werden.', ['status' => $exception->getCode()]);

            throw $exception;
        }

        $observedAt = CarbonImmutable::now('UTC')->startOfSecond();
        $snapshot = ['observed_at' => $observedAt->toIso8601String(), 'stations' => array_values($stations)];
        if ($persist) {
            $this->store($stations, $observedAt);
        }
        Cache::put(self::SNAPSHOT, $snapshot, now()->addDay());
        Cache::forget(self::FAILED);

        return $snapshot;
    }

    private function store(array $stations, CarbonImmutable $observedAt): void
    {
        DB::transaction(function () use ($stations, $observedAt): void {
            $locations = $readings = [];
            foreach ($stations as $station) {
                $locations[] = Arr::except($station, ['is_open', ...FuelReading::GRADES]) + ['last_seen_at' => $observedAt];
                $readings[] = Arr::only($station, ['is_open', ...FuelReading::GRADES]) + [
                    'station_id' => $station['id'],
                    'observed_at' => $observedAt,
                    'valid_until' => $observedAt->addMinutes(5),
                    'source' => 'live',
                ];
            }

            FuelStation::query()->upsert($locations, ['id']);
            FuelReading::query()->upsert($readings, ['station_id', 'observed_at', 'source']);
        });
    }

    private function latestMeasurement(): ?array
    {
        $readings = FuelReading::query()->with('station')
            ->where('source', 'live')
            ->where('observed_at', FuelReading::query()->selectRaw('MAX(observed_at)')->where('source', 'live'))
            ->get();

        if ($readings->isEmpty()) {
            return null;
        }

        return [
            'observed_at' => $readings->first()->observed_at->toIso8601String(),
            'stations' => $readings->map(fn (FuelReading $reading): array => [
                ...$reading->station->except('last_seen_at'),
                ...$reading->only(['is_open', ...FuelReading::GRADES]),
            ])->all(),
        ];
    }
}

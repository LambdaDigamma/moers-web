<?php

namespace Modules\Fuel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\Csv\Reader;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;
use UnexpectedValueException;

class FuelArchive
{
    public function __construct(private readonly MoersBoundary $boundary) {}

    /** @return array{readings: int, unmatched: int}|null */
    public function importDay(string $base, CarbonImmutable $day): ?array
    {
        $path = $day->format('Y/m/Y-m-d');
        $stationFile = "{$base}/stations/{$path}-stations.csv";
        $priceFile = "{$base}/prices/{$path}-prices.csv";
        if (! is_file($priceFile) || ! is_file($stationFile)) {
            return null;
        }

        $start = $day->startOfDay()->utc();
        $end = $day->startOfDay()->addDay()->utc();
        [$stations, $known] = $this->stations($stationFile);
        $changes = $this->midnightPrices($stations, $start);
        $unknown = [];
        $hasRecords = false;
        $entries = $this->records($priceFile, ['date', 'station_uuid', ...FuelReading::GRADES]);
        foreach ($entries as $row) {
            $hasRecords = true;
            $id = strtolower(trim($row['station_uuid'] ?? ''));
            if (! isset($known[$id])) {
                $unknown[$id] = true;
            }
            if (! isset($stations[$id])) {
                continue;
            }

            $date = trim($row['date'] ?? '');
            if (! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $date)) {
                throw new UnexpectedValueException('Ungültiger Zeitstempel im Preisarchiv.');
            }
            $at = CarbonImmutable::parse($date, 'Europe/Berlin')->utc();
            if ($at < $start || $at >= $end) {
                throw new UnexpectedValueException('Zeitstempel außerhalb des Importtags.');
            }

            $prices = [];
            foreach (FuelReading::GRADES as $grade) {
                $value = trim($row[$grade] ?? '');
                $removed = ($row[$grade.'change'] ?? '') === '2';
                $prices[$grade] = $removed ? null : FuelReading::milliEuro($value);
                if (! $removed && $value !== '' && $prices[$grade] === null && (! is_numeric($value) || (float) $value !== 0.0)) {
                    throw new UnexpectedValueException("Ungültiger Preis für {$grade} im Preisarchiv.");
                }
            }
            $changes[$id][$at->timestamp] = $prices;
        }

        if (! $hasRecords) {
            throw new UnexpectedValueException('Leere Tagesdatei im Preisarchiv.');
        }

        $readings = [];
        foreach ($changes as $id => $events) {
            ksort($events, SORT_NUMERIC);
            $until = $end;
            foreach (array_reverse($events, true) as $timestamp => $prices) {
                $at = CarbonImmutable::createFromTimestampUTC($timestamp);
                $readings[] = [
                    'station_id' => $id,
                    'observed_at' => $at,
                    'valid_until' => $until,
                    'source' => 'archive',
                    'is_open' => null,
                    ...$prices,
                ];
                $until = $at;
            }
        }

        $result = ['readings' => count($readings), 'unmatched' => count($unknown)];
        DB::transaction(function () use ($day, $stations, $readings, $result, $start, $end): void {
            $newer = FuelStation::query()->whereIn('id', array_keys($stations))
                ->where('last_seen_at', '>=', $end)->pluck('id')->flip()->all();
            $locations = array_map(fn (array $station): array => $station + [
                'last_seen_at' => $end->subSecond(),
            ], array_diff_key($stations, $newer));
            FuelStation::query()->upsert(array_values($locations), ['id']);

            FuelReading::query()->where('source', 'archive')
                ->where('observed_at', '>=', $start)->where('observed_at', '<', $end)->delete();
            foreach (array_chunk($readings, 1000) as $chunk) {
                FuelReading::query()->insert($chunk);
            }
            DB::table('fuel_import_days')->updateOrInsert(
                ['day' => $day->toDateString()],
                $result + ['imported_at' => now()],
            );
        });

        FuelHistory::forgetTips();

        return $result;
    }

    /** @return array{array<string, array>,array<string, true>} */
    private function stations(string $file): array
    {
        $stations = $known = [];
        foreach ($this->records($file, ['uuid', 'name', 'latitude', 'longitude']) as $row) {
            $id = strtolower(trim($row['uuid'] ?? ''));
            if (! Str::isUuid($id)) {
                continue;
            }

            $latitude = (float) $row['latitude'];
            $longitude = (float) $row['longitude'];
            if (! $latitude || ! $longitude) {
                continue;
            }
            $known[$id] = true;
            if ($latitude < 51.3 || $latitude > 51.6 || $longitude < 6.5 || $longitude > 6.8) {
                continue;
            }
            $stations[$id] = [
                'id' => $id,
                'name' => trim($row['name'] ?? '') ?: 'Tankstelle',
                'brand' => trim($row['brand'] ?? '') ?: null,
                'street' => trim($row['street'] ?? ''),
                'house_number' => trim($row['house_number'] ?? '') ?: null,
                'post_code' => trim($row['post_code'] ?? ''),
                'city' => trim($row['city'] ?? 'Moers'),
                'latitude' => $latitude,
                'longitude' => $longitude,
            ];
        }

        $stations = $this->boundary->withinCity($stations);
        if (! $stations) {
            throw new UnexpectedValueException('Keine Moerser Tankstelle im Stationsverzeichnis gefunden.');
        }

        return [$stations, $known];
    }

    /**
     * Only carry a known price across adjacent, imported days for the same station.
     *
     * @return array<string, array<int, array<string, ?int>>>
     */
    private function midnightPrices(array $stations, CarbonImmutable $start): array
    {
        $changes = [];
        $previous = FuelReading::query()->where('source', 'archive')
            ->whereIn('station_id', array_keys($stations))
            ->where('observed_at', '>=', $start->subHours(25))
            ->where('valid_until', $start)->get();

        foreach ($previous as $reading) {
            $changes[$reading->station_id][$start->timestamp] = $reading->only(FuelReading::GRADES);
        }

        return $changes;
    }

    private function records(string $file, array $required): iterable
    {
        $csv = Reader::from($file, 'r')->setHeaderOffset(0)->setEscape('');
        if (array_diff($required, $csv->getHeader())) {
            throw new UnexpectedValueException('Unerwartete CSV-Spalten in '.basename($file));
        }

        return $csv->getRecords();
    }
}

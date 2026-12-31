<?php

namespace Modules\Fuel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Fuel\Models\FuelReading;

class FuelHistory
{
    public const PERIODS = ['24h', '7d', '30d', '1y', 'all'];

    private const LOCAL_TIME = 'Europe/Berlin';

    private const TIPS = 'fuel.weekly_tips';

    public function series(string $station, string $grade, string $period): array
    {
        $now = CarbonImmutable::now(self::LOCAL_TIME);
        $from = match ($period) {
            '24h' => $now->utc()->subDay(),
            '7d' => $now->subDays(7),
            '30d' => $now->subDays(30),
            '1y' => $now->subYearNoOverflow(),
            'all' => CarbonImmutable::parse('2014-06-01', self::LOCAL_TIME),
        };
        $resolution = match ($period) {
            '24h' => 'sample',
            '7d' => 'hour',
            '30d', '1y' => 'day',
            'all' => 'month',
        };
        $column = match ($grade) {
            'e5' => 'e5',
            'e10' => 'e10',
            'diesel' => 'diesel',
        };

        $sql = $this->intervals(oneStation: true);
        if ($resolution === 'sample') {
            $sql .= <<<SQL

                SELECT starts AS bucket, starts, ends, {$column} AS price, source = 'archive' AS archived
                FROM effective WHERE {$column} IS NOT NULL ORDER BY starts
                SQL;
        } else {
            $sql .= $this->hours().<<<SQL

                SELECT date_trunc('{$resolution}', hour, 'Europe/Berlin') AS bucket,
                    MIN(starts) AS starts, MAX(ends) AS ends,
                    ROUND(SUM({$column} * duration) / SUM(duration))::int AS price,
                    BOOL_OR(source = 'archive') AS archived
                FROM hours WHERE {$column} IS NOT NULL
                GROUP BY bucket ORDER BY bucket
                SQL;
        }

        $rows = DB::select($sql, [$from->toIso8601String(), $now->addSecond()->toIso8601String(), $station]);
        $points = [];
        $previousEnd = null;
        foreach ($rows as $row) {
            $points[] = [
                'at' => CarbonImmutable::parse($row->bucket)->timestamp,
                'price' => (int) $row->price,
                'gap_before' => $previousEnd !== null && CarbonImmutable::parse($row->starts)->greaterThan($previousEnd),
            ];
            $previousEnd = CarbonImmutable::parse($row->ends);
        }

        return [
            'grade' => $grade,
            'period' => $period,
            'resolution' => $resolution,
            'from' => $rows ? CarbonImmutable::parse($rows[0]->starts)->toIso8601String() : null,
            'to' => $rows ? CarbonImmutable::parse(end($rows)->ends)->toIso8601String() : null,
            'archived' => in_array(true, array_column($rows, 'archived'), true),
            'points' => $points,
        ];
    }

    /** @return array{from: string, to: string, archived: bool, grades: array<string, list<array>>}|null */
    public function tips(): ?array
    {
        $end = CarbonImmutable::now(self::LOCAL_TIME)->startOfWeek();
        $start = $end->subWeeks(8)->max(CarbonImmutable::parse('2027-01-01', self::LOCAL_TIME)->startOfWeek()->addWeek());
        if ($start->addWeeks(4) > $end) {
            return null;
        }

        return Cache::remember(self::TIPS, $end->addWeek(), function () use ($start, $end): ?array {
            $sql = $this->intervals().$this->hours().<<<'SQL'
                , station_hours AS (
                    SELECT station_id, grade, (hour AT TIME ZONE 'Europe/Berlin') AS local_hour,
                        SUM(price * duration) / SUM(duration) AS price, BOOL_OR(source = 'archive') AS archived
                    FROM hours
                    CROSS JOIN LATERAL (VALUES ('diesel', diesel), ('e5', e5), ('e10', e10)) AS grades(grade, price)
                    WHERE price IS NOT NULL
                    GROUP BY station_id, grade, local_hour
                    HAVING SUM(duration) >= 45 * 60
                ), city_hours AS (
                    SELECT grade, local_hour, AVG(price) AS price, BOOL_OR(archived) AS archived
                    FROM station_hours GROUP BY grade, local_hour
                ), comparison AS (
                    SELECT grade, EXTRACT(ISODOW FROM local_hour)::int AS weekday,
                        EXTRACT(HOUR FROM local_hour)::int AS hour, AVG(price) AS price, COUNT(*) AS weeks, BOOL_OR(archived) AS archived
                    FROM city_hours GROUP BY grade, weekday, hour HAVING COUNT(*) >= 4
                )
                SELECT DISTINCT ON (grade, weekday) grade, weekday, hour, ROUND(price)::int AS price, weeks, archived
                FROM comparison ORDER BY grade, weekday, comparison.price, hour
                SQL;

            $rows = DB::select($sql, [$start->toIso8601String(), $end->toIso8601String()]);
            $grades = array_fill_keys(FuelReading::GRADES, []);
            foreach ($rows as $row) {
                $grades[$row->grade][] = [
                    'weekday' => $row->weekday,
                    'hour' => $row->hour,
                    'price' => $row->price,
                    'weeks' => $row->weeks,
                ];
            }

            return [
                'from' => $start->toDateString(),
                'to' => $end->subDay()->toDateString(),
                'archived' => in_array(true, array_column($rows, 'archived'), true),
                'grades' => $grades,
            ];
        });
    }

    public static function forgetTips(): void
    {
        Cache::forget(self::TIPS);
    }

    /**
     * Clip live observations to the next observation and to their five-minute lifetime.
     * Subtract archive coverage per station so the same minute never contributes twice.
     */
    private function intervals(bool $oneStation = false): string
    {
        $filter = $oneStation ? 'AND station_id = ?' : '';

        return <<<SQL
            WITH bounds AS (
                SELECT ?::timestamptz AS lo, ?::timestamptz AS hi
            ), observations AS (
                SELECT station_id, source, is_open, diesel, e5, e10,
                    GREATEST(observed_at, lo) AS starts,
                    GREATEST(lo, LEAST(valid_until, hi, LEAD(observed_at) OVER (
                        PARTITION BY station_id, source ORDER BY observed_at
                    ))) AS ends
                FROM fuel_readings CROSS JOIN bounds
                WHERE observed_at >= lo - INTERVAL '25 hours' AND observed_at < hi AND valid_until > lo
                {$filter}
            ), covered AS (
                SELECT station_id, range_agg(tstzrange(starts, ends)) AS periods
                FROM observations WHERE source = 'archive' GROUP BY station_id
            ), effective AS (
                SELECT station_id, source, diesel, e5, e10, starts, ends FROM observations
                WHERE source = 'archive' AND ends > starts
                UNION ALL
                SELECT station_id, source, diesel, e5, e10, lower(part), upper(part)
                FROM observations LEFT JOIN covered USING (station_id)
                CROSS JOIN LATERAL unnest(
                    tstzmultirange(tstzrange(starts, ends)) - COALESCE(periods, '{}'::tstzmultirange)
                ) AS part
                WHERE source = 'live' AND is_open
            )
            SQL;
    }

    /** Split at real hour boundaries before grouping in local time, including on DST days. */
    private function hours(): string
    {
        return <<<'SQL'
            , hours AS (
                SELECT station_id, source, diesel, e5, e10, hour,
                    GREATEST(starts, hour) AS starts, LEAST(ends, hour + INTERVAL '1 hour') AS ends,
                    EXTRACT(EPOCH FROM LEAST(ends, hour + INTERVAL '1 hour') - GREATEST(starts, hour)) AS duration
                FROM effective CROSS JOIN LATERAL generate_series(
                    date_trunc('hour', starts), ends - INTERVAL '1 microsecond', INTERVAL '1 hour'
                ) AS hour
            )
            SQL;
    }
}

<?php

namespace Modules\Waste\Imports;

use Modules\Waste\Enums\WasteType;
use RuntimeException;

/** A complete, validated export. No database changes take place while reading ENNI. */
final class EnniWasteCalendar
{
    /** @var array<int, array{name: string, street_addition: ?string, annual_tours: array<int, array<string, int>>}> */
    public private(set) array $streets = [];

    /** @var array<string, array<string, string>> */
    public private(set) array $dates = [];

    /** @var array<int, int> Number of individual pickups per year. */
    public private(set) array $pickups = [];

    private function __construct(private readonly EnniCsv $source) {}

    public static function load(EnniCsv $source): self
    {
        $calendar = new self($source);
        foreach ($calendar->readRegister() as $year => $ids) {
            $calendar->readYear($year, $ids);
        }

        return $calendar;
    }

    /** @return array<int, array<int, true>> */
    private function readRegister(): array
    {
        $years = [];
        $file = 'strassenverzeichnis.csv';
        foreach ($this->source->rows($file, ['strasse_id', 'strasse', 'zusatz', 'jahre']) as $line => $row) {
            $id = $this->positiveInteger($row['strasse_id'], $file, $line);
            if (isset($this->streets[$id]) || trim($row['strasse']) === '') {
                throw new RuntimeException("{$file}: duplicate ID or missing name at row {$line}.");
            }

            $this->streets[$id] = [
                'name' => $row['strasse'],
                'street_addition' => $row['zusatz'] === '' ? null : $row['zusatz'],
                'annual_tours' => [],
            ];

            foreach (explode(',', $row['jahre']) as $year) {
                $year = trim($year);
                if (! preg_match('/^20[0-9]{2}$/D', $year) || isset($years[$year][$id])) {
                    throw new RuntimeException("{$file}: invalid or duplicate year at row {$line}.");
                }
                $years[$year][$id] = true;
            }
        }

        if (! isset($years[now('Europe/Berlin')->year])) {
            throw new RuntimeException("{$file}: no streets for the current year.");
        }

        ksort($years);

        return $years;
    }

    /** @param array<int, true> $ids */
    private function readYear(int $year, array $ids): void
    {
        $types = [];
        foreach (WasteType::cases() as $type) {
            $types[$type->enniKey()] = $type->value;
        }

        $routes = $this->readRoutes($year, $ids, $types);
        $days = $this->readDistrictCalendar($year, $routes);

        foreach ($days as $date => $groups) {
            foreach ($types as $key => $type) {
                $tours = $groups[$key] ?? [];
                sort($tours, SORT_NUMERIC);
                $this->dates[$date][$type.'_tours'] = implode(',', $tours);
            }
        }
    }

    /**
     * @param  array<int, true>  $ids
     * @param  array<string, string>  $types
     * @return array<string, array<int, list<int>>>
     */
    private function readRoutes(int $year, array $ids, array $types): array
    {
        $columns = ['strasse_id', 'strasse', 'zusatz'];
        foreach (array_keys($types) as $key) {
            $columns[] = 'bezirk_'.$key;
        }

        $routes = [];
        $file = "strassen-{$year}.csv";
        foreach ($this->source->rows($file, $columns) as $line => $row) {
            $id = $this->positiveInteger($row['strasse_id'], $file, $line);
            if (! isset($ids[$id]) || $row['strasse'] !== $this->streets[$id]['name']
                || $row['zusatz'] !== ($this->streets[$id]['street_addition'] ?? '')) {
                throw new RuntimeException("{$file}: street {$id} does not match the register at row {$line}.");
            }
            unset($ids[$id]);

            foreach ($types as $key => $type) {
                $district = $this->positiveInteger($row['bezirk_'.$key], $file, $line);
                $this->streets[$id]['annual_tours'][$year][$type] = $district;
                $routes[$key][$district][] = $id;
            }
        }
        if ($ids) {
            throw new RuntimeException("{$file}: missing ".count($ids).' streets from the register.');
        }

        return $routes;
    }

    /**
     * @param  array<string, array<int, list<int>>>  $routes
     * @return array<string, array<string, array<int, int>>>
     */
    private function readDistrictCalendar(int $year, array $routes): array
    {
        $days = [];
        $expected = [];
        $covered = [];
        $file = "termine-{$year}.csv";
        foreach ($this->source->rows($file, ['datum', 'abfallart', 'bezirk']) as $line => $row) {
            $date = $row['datum'];
            $key = $row['abfallart'];
            $district = $this->positiveInteger($row['bezirk'], $file, $line);
            if (! preg_match("/^{$year}-([0-9]{2})-([0-9]{2})$/D", $date, $parts)
                || ! checkdate((int) $parts[1], (int) $parts[2], $year)) {
                throw new RuntimeException("{$file}: invalid collection date at row {$line}.");
            }

            if (! isset($routes[$key][$district]) || isset($days[$date][$key][$district])) {
                throw new RuntimeException("{$file}: unknown or duplicate collection at row {$line}.");
            }
            $days[$date][$key][$district] = $district;
            $covered[$key][$district] = true;
            foreach ($routes[$key][$district] as $id) {
                $expected["{$id}:{$date}:{$key}"] = true;
            }
        }

        foreach ($routes as $key => $districts) {
            if (array_diff_key($districts, $covered[$key] ?? [])) {
                throw new RuntimeException("{$file}: missing dates for a {$key} district.");
            }
        }

        $this->pickups[$year] = $this->verifyPickups($year, $expected);
        ksort($days);

        return $days;
    }

    /** @param array<string, true> $expected */
    private function verifyPickups(int $year, array $expected): int
    {
        $file = "termine-nach-strasse-{$year}.csv";
        $count = count($expected);
        foreach ($this->source->rows($file, ['strasse_id', 'datum', 'abfallart']) as $line => $row) {
            $pickup = $row['strasse_id'].':'.$row['datum'].':'.$row['abfallart'];
            if (! isset($expected[$pickup])) {
                throw new RuntimeException("{$file}: inconsistent or duplicate pickup at row {$line}.");
            }

            unset($expected[$pickup]);
        }
        if ($expected) {
            throw new RuntimeException("{$file}: missing pickups from the district calendar (".count($expected).').');
        }

        return $count;
    }

    private function positiveInteger(string $value, string $file, int $line): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($number === false) {
            throw new RuntimeException("{$file}: invalid ID or district at row {$line}.");
        }

        return $number;
    }
}

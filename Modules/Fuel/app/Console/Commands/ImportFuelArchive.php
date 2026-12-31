<?php

namespace Modules\Fuel\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Fuel\Services\FuelArchive;
use Throwable;

class ImportFuelArchive extends Command
{
    protected $signature = 'fuel:import {directory : Local Tankerkönig repository with prices and stations}
        {--from= : First date (YYYY-MM-DD)}
        {--to= : Last date (YYYY-MM-DD)}
        {--rebuild : Reimport completed days, e.g. after filling a gap}';

    protected $description = 'Import the authorised local Tankerkönig archive for Moers, one day at a time';

    public function handle(FuelArchive $archive): int
    {
        $base = rtrim($this->argument('directory'), '/');
        $files = glob($base.'/prices/*/*/????-??-??-prices.csv');
        if (empty($files)) {
            $this->error('Keine Tagesdateien unter prices/JJJJ/MM/ gefunden.');

            return self::FAILURE;
        }

        $range = [
            'from' => $this->option('from') ?? substr(basename($files[0]), 0, 10),
            'to' => $this->option('to') ?? substr(basename(end($files)), 0, 10),
        ];
        if (Validator::make($range, [
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d', 'after_or_equal:from'],
        ])->fails()) {
            $this->error('Ungültiger Zeitraum. Bitte Start- und Enddatum als JJJJ-MM-TT angeben.');

            return self::INVALID;
        }

        $start = CarbonImmutable::parse($range['from'], 'Europe/Berlin');
        $end = CarbonImmutable::parse($range['to'], 'Europe/Berlin');
        $done = DB::table('fuel_import_days')->whereBetween('day', array_values($range))->pluck('day')->flip();
        $imported = $skipped = $missing = $unmatched = 0;
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $date = $day->toDateString();
            if (! $this->option('rebuild') && $done->has($date)) {
                $skipped++;

                continue;
            }

            try {
                $result = $archive->importDay($base, $day);
            } catch (Throwable $exception) {
                $this->error("{$date} nicht übernommen. ".$exception->getMessage());

                return self::FAILURE;
            }
            if ($result === null) {
                $this->warn("{$date} fehlt im Preis- oder Stationsverzeichnis.");
                $missing++;

                continue;
            }

            $imported++;
            $unmatched += $result['unmatched'];
            $this->line("{$date} · {$result['readings']} Messwerte · {$result['unmatched']} unbekannte Stations-IDs");
        }

        $days = DB::table('fuel_import_days')->selectRaw('MIN(day) AS first_day, MAX(day) AS last_day')->first();
        $this->info("{$imported} Tage importiert, {$skipped} bereits vorhanden, {$missing} fehlen, {$unmatched} unbekannte Stations-IDs.");
        if ($days->first_day) {
            $this->info("Archivstand {$days->first_day} bis {$days->last_day}");
        }

        return $missing ? self::FAILURE : self::SUCCESS;
    }
}

<?php

namespace Modules\Waste\Console\Commands;

use Illuminate\Console\Command;
use Modules\Waste\Imports\EnniCsv;
use Modules\Waste\Imports\EnniWasteCalendar;
use Modules\Waste\Imports\ImportEnniCalendar;
use RuntimeException;

class ImportEnniWasteCalendar extends Command
{
    protected $signature = 'waste:import-enni
        {--directory= : Read the complete CSV export from a local directory instead of ENNI_WASTE_URL}
        {--dry-run : Validate all years and show the changes without writing them}';

    protected $description = 'Check ENNI street and district calendars and import all published years together';

    public function handle(ImportEnniCalendar $import): int
    {
        $this->line('Source: ENNI, abfallkalender.enni.de (dl-de/by-2-0, https://www.govdata.de/dl-de/by-2-0)');

        try {
            $calendar = EnniWasteCalendar::load(new EnniCsv(directory: $this->option('directory')));
            $changes = $import->handle(calendar: $calendar, dryRun: $this->option('dry-run'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($calendar->pickups as $year => $count) {
            $this->line("{$year} — {$count} verified pickups");
        }

        $this->line(sprintf('%d street IDs, %d collection dates', count($calendar->streets), count($calendar->dates)));
        $this->info(sprintf(
            '%s — %d streets to save, %d to remove, %d dates to insert, %d to replace or remove.',
            $this->option('dry-run') ? 'Dry run' : 'Imported',
            $changes['streets'], $changes['removed'], $changes['dates'], $changes['obsolete'],
        ));

        return self::SUCCESS;
    }
}

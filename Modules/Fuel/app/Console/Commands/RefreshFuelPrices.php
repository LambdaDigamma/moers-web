<?php

namespace Modules\Fuel\Console\Commands;

use Illuminate\Console\Command;
use Modules\Fuel\Services\FuelPrices;
use RuntimeException;

class RefreshFuelPrices extends Command
{
    protected $signature = 'fuel:refresh {--resume : Resume after the provider has restored access}';

    protected $description = 'Fetch and save the current fuel prices in Moers';

    public function handle(FuelPrices $prices): int
    {
        if ($this->option('resume')) {
            $prices->resume();
            if (! config('services.tankerkoenig.scheduled')) {
                $this->info('Abrufe bei Seitenaufruf sind wieder freigegeben.');

                return self::SUCCESS;
            }
        }

        try {
            $count = $prices->refresh();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Preise für {$count} Tankstellen gespeichert.");

        return self::SUCCESS;
    }
}

<?php

namespace Modules\Multimedia\Console\Commands;

use ICal\ICal;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Modules\Multimedia\Models\RadioBroadcast;

class LoadRadio extends Command
{
    protected $signature = 'radio-broadcasts:load';

    protected $description = 'Loads radio broadcasts';

    public function handle(): int
    {
        try {
            $this->info('Loading radio broadcasts...');

            $nextYear = Carbon::now()->addYear()->year;
            $calendar = Http::get("http://www.buergerfunk-moers.de/events/?ical=1&tribe_display=custom&end_date={$nextYear}")
                ->throw()
                ->body();

            $cal = new ICal(options: [
                'defaultTimeZone' => 'UTC',
            ]);
            $cal->initString($calendar);

            if (! isset($cal->cal['VCALENDAR'])) {
                throw new \UnexpectedValueException('The radio feed is not a valid iCalendar document.');
            }

            $this->info('Found '.count($cal->events()).' upcoming or previous broadcasts.');

            $broadcasts = collect($cal->events())->map(function ($event) {
                return RadioBroadcast::updateOrCreate([
                    'uid' => $event->uid,
                ], [
                    'title' => $event->summary,
                    'description' => $event->description,
                    'url' => $event->url,
                    'attach' => $event->attach ?? null,
                    'starts_at' => Carbon::parse($event->dtstart, 'Europe/Berlin')->setTimezone('UTC'),
                    'ends_at' => Carbon::parse($event->dtend, 'Europe/Berlin')->setTimezone('UTC'),
                ]);
            });

            $this->info('Created or updated broadcasts.');

            $this->table(['Name', 'Start (UTC)', 'End (UTC)'], $broadcasts->map(function ($broadcast) {
                return [
                    $broadcast->title,
                    $broadcast->starts_at,
                    $broadcast->ends_at,
                ];
            }));

        } catch (\Exception $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

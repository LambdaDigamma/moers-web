<?php

namespace Modules\Waste\Imports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Management\Models\Organisation;
use Modules\Waste\Models\RubbishScheduleItem;
use Modules\Waste\Models\RubbishStreet;
use RuntimeException;

final class ImportEnniCalendar
{
    /** @return array{streets: int, removed: int, dates: int, obsolete: int} */
    public function handle(EnniWasteCalendar $calendar, bool $dryRun): array
    {
        $owner = Organisation::city();
        [$streets, $removed] = $this->streetChanges($calendar, $owner);
        [$dates, $obsolete] = $this->dateChanges($calendar);

        if (! $dryRun) {
            DB::transaction(function () use ($owner, $removed, $streets, $dates, $obsolete): void {
                RubbishStreet::ownedBy($owner)->whereIn('id', $removed)->delete();
                foreach (array_chunk($streets, 200) as $batch) {
                    RubbishStreet::upsert($batch, ['id']);
                }

                RubbishScheduleItem::whereIn('date', $obsolete)->delete();
                foreach (array_chunk($dates, 200) as $batch) {
                    RubbishScheduleItem::insert($batch);
                }
            });
        }

        return [
            'streets' => count($streets),
            'removed' => count($removed),
            'dates' => count($dates),
            'obsolete' => count($obsolete),
        ];
    }

    /** @return array{list<array<string, mixed>>, list<int>} */
    private function streetChanges(EnniWasteCalendar $calendar, Organisation $owner): array
    {
        $years = array_keys($calendar->pickups);
        $current = now('Europe/Berlin')->year;
        $existing = RubbishStreet::query()
            ->whereIn('year', $years)
            ->orWhereIn('id', array_keys($calendar->streets))
            ->get()->keyBy('id');

        $streets = [];
        foreach ($calendar->streets as $id => $entry) {
            $street = $existing->get($id);
            if ($street && $street->organisation_id !== $owner->id) {
                throw new RuntimeException("Street {$id} belongs to another organisation.");
            }

            $assignments = $entry['annual_tours'];
            $year = isset($assignments[$current]) ? $current : array_key_last($assignments);
            // PostgreSQL treats numeric JSON path components as array offsets.
            $entry['annual_tours'] = [];
            foreach ($assignments as $serviceYear => $tours) {
                $entry['annual_tours']["year_{$serviceYear}"] = $tours;
            }
            $attributes = $entry + ['id' => $id, 'year' => $year, 'organisation_id' => $owner->id];
            foreach ($assignments[$year] as $type => $district) {
                $attributes[$type.'_tour'] = $district;
            }

            $street ??= new RubbishStreet;
            $street->fill($attributes);
            if ($street->isDirty()) {
                $streets[] = array_intersect_key($street->getAttributes(), $attributes);
            }
        }

        $removed = $existing->where('organisation_id', $owner->id)
            ->reject(fn (RubbishStreet $street): bool => isset($calendar->streets[$street->id]))->modelKeys();

        return [$streets, $removed];
    }

    /** @return array{list<array<string, mixed>>, list<string>} */
    private function dateChanges(EnniWasteCalendar $calendar): array
    {
        $years = array_keys($calendar->pickups);
        if (RubbishScheduleItem::query()->whereYear('date', '>', max($years))->exists()) {
            throw new RuntimeException('The export ends before the last stored calendar year. Use the complete ENNI export.');
        }

        $stored = RubbishScheduleItem::query()->where(function (Builder $query) use ($years): void {
            foreach ($years as $year) {
                $query->orWhereYear('date', $year);
            }
        })->get()->toBase()->groupBy('date');

        $dates = [];
        $obsolete = $stored->except(array_keys($calendar->dates))->keys()->all();
        foreach ($calendar->dates as $date => $tours) {
            $rows = $stored->get($date);
            if ($rows && $rows->count() === 1 && ! $rows->first()->fill($tours)->isDirty()) {
                continue;
            }

            if ($rows) {
                $obsolete[] = $date;
            }
            $dates[] = ['date' => $date, ...$tours, 'created_at' => now(), 'updated_at' => now()];
        }

        return [$dates, $obsolete];
    }
}

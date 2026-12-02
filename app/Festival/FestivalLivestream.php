<?php

namespace App\Festival;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Events\Models\LivestreamSchedule;

/**
 * The livestream the festival apps show: the schedule that is running now or starts next, and
 * when it starts. Without such a schedule the configured start date (`festival.stream.start_date`)
 * announces the stream.
 */
final readonly class FestivalLivestream
{
    public function __construct(public ?LivestreamSchedule $schedule) {}

    /**
     * @param  array<array-key, mixed>  $with  Relations to eager-load on the schedule.
     */
    public static function currentOrNext(array $with = []): self
    {
        return new self(
            LivestreamSchedule::query()
                ->with($with)
                ->where(fn (Builder $query) => $query->where('end_date', '>=', now())->orWhere('start_date', '>=', now()))
                ->orderBy('start_date')
                ->first()
        );
    }

    public function startsAt(): ?Carbon
    {
        if ($this->schedule?->start_date !== null) {
            return $this->schedule->start_date;
        }

        $configured = config('festival.stream.start_date');

        return is_string($configured) && $configured !== '' ? Carbon::parse($configured) : null;
    }
}

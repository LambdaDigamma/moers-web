<?php

namespace Modules\Parking\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Models\ParkingAreaOccupancy;
use stdClass;

class ParkingOccupancyHistory
{
    /**
     * @return Collection<int, stdClass>
     */
    public function forArea(ParkingArea $parkingArea): Collection
    {
        return Cache::remember(
            key: 'parking_area_hourly_occupancy_'.$parkingArea->id,
            ttl: 1,
            callback: function () use ($parkingArea): Collection {
                $query = ParkingAreaOccupancy::query()
                    ->where('parking_area_id', $parkingArea->id);

                if ($query->getConnection()->getDriverName() === 'pgsql') {
                    $query->selectRaw("AVG(occupancy_rate) AS occupancy_rate, EXTRACT(HOUR FROM DATE_TRUNC('hour', created_at)) AS hour, DATE_TRUNC('hour', created_at) as hour_timestamp")
                        ->whereRaw("created_at >= NOW() - INTERVAL '23 hours'");
                } else {
                    $query->selectRaw('avg(occupancy_rate) as occupancy_rate, HOUR(created_at) as hour, DATE_FORMAT(created_at, "%Y-%m-%d %H:00:00") as hour_timestamp')
                        ->whereRaw('created_at >= NOW() - INTERVAL 23 HOUR');
                }

                return $query->groupBy('hour_timestamp')
                    ->orderBy('hour_timestamp')
                    ->toBase()
                    ->get();
            },
        );
    }
}

<?php

namespace Modules\Fuel\Services;

use Illuminate\Support\Facades\DB;

class MoersBoundary
{
    /**
     * GeoBasis NRW, DVG1 Gemeindeflächen, KN 05170024, 2025-11-12, DL-DE/Zero-2.0.
     * Transform EPSG:4326 WFS latitude/longitude pairs to GeoJSON longitude/latitude.
     *
     * @param  array<string, array{id: string, latitude: float, longitude: float}>  $stations
     * @return array<string, array>
     */
    public function withinCity(array $stations): array
    {
        if ($stations === []) {
            return [];
        }

        $matches = DB::select(<<<'SQL'
            SELECT id FROM jsonb_to_recordset(?::jsonb) AS point(id text, latitude float8, longitude float8)
            WHERE ST_Covers(
                ST_SetSRID(ST_GeomFromGeoJSON(?::text), 4326),
                ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)
            )
            SQL, [
            json_encode(array_values($stations), JSON_THROW_ON_ERROR),
            file_get_contents(module_path('Fuel', 'resources/geo/moers.geojson')),
        ]);

        return array_intersect_key($stations, array_flip(array_column($matches, 'id')));
    }
}

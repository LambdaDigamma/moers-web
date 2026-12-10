<?php

namespace Modules\Parking\Models;

use App\Models\Model;
use App\Support\DataSource;
use App\Support\DataSourceContact;
use Clickbar\Magellan\Database\Eloquent\HasPostgisColumns;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use Modules\Parking\Database\Factories\ParkingAreaFactory;
use OpenApi\Attributes as OA;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[OA\Schema(
    schema: 'ParkingArea',
    required: ['id', 'name', 'slug'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'slug', type: 'string'),
        new OA\Property(
            property: 'location',
            description: 'A GeoJSON point.',
            required: ['type', 'coordinates'],
            properties: [
                new OA\Property(property: 'type', type: 'string', enum: ['Point']),
                new OA\Property(property: 'coordinates', description: 'Longitude and latitude.', type: 'array', items: new OA\Items(type: 'number'), maxItems: 2, minItems: 2),
            ],
            type: 'object',
            nullable: true,
        ),
        new OA\Property(property: 'current_opening_state', type: 'string', enum: ['open', 'closed', 'unknown', null], nullable: true),
        new OA\Property(property: 'capacity', type: 'integer', nullable: true),
        new OA\Property(property: 'occupied_sites', type: 'integer', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ParkingAreaOccupancy',
    description: 'The average occupancy rate of a parking area within one hour.',
    required: ['occupancy_rate', 'hour', 'hour_timestamp'],
    properties: [
        new OA\Property(property: 'occupancy_rate', type: 'number'),
        new OA\Property(property: 'hour', type: 'number', description: 'The hour of the day, 0 to 23.'),
        new OA\Property(property: 'hour_timestamp', type: 'string', description: 'The start of the hour.'),
    ],
    type: 'object',
)]
class ParkingArea extends Model implements HasMedia
{
    use BelongsToOrganisation;
    use HasFactory;
    use HasPostgisColumns;
    use InteractsWithMedia;

    const string OPEN = 'open';

    const string CLOSED = 'closed';

    const string UNKNOWN = 'unknown';

    const int FEED_OUTDATED_AFTER_HOURS = 6;

    protected array $postgisColumns = [
        'location' => [
            'type' => 'geometry',
            'srid' => 4326,
        ],
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('snapshot_light')->singleFile();
        $this->addMediaCollection('snapshot_dark')->singleFile();
    }

    public function isOpen(): bool
    {
        return $this->current_opening_state == self::OPEN;
    }

    public function isClosed(): bool
    {
        return $this->current_opening_state == self::CLOSED;
    }

    public function freeSites(): int
    {
        return ($this->capacity ?? 0) - ($this->occupied_sites ?? 0);
    }

    /**
     * The city's Parkleitsystem, which reports the occupancy of every area. The importer copies the
     * system's own timestamp into `updated_at`, so the latest one stays put while the city's feed is
     * down, and the occupancy counts as outdated once no area has reported for several hours.
     */
    public static function dataSource(): DataSource
    {
        $latestReport = static::query()->max('updated_at');

        return new DataSource(
            id: 'moers-parkleitsystem',
            name: 'Parkleitsystem der Stadt Moers',
            url: 'https://www.moers.de/rathaus-politik/rathaus/dienstleistungen/parkleitsystem',
            updatedAt: $latestReport ? Carbon::parse($latestReport) : null,
            outdatedAfterSeconds: self::FEED_OUTDATED_AFTER_HOURS * 3600,
            contact: new DataSourceContact(
                name: 'Fachdienst Straßen- und Verkehrsplanung der Stadt Moers',
                email: 'Verkehrsplanung@Moers.de',
                phone: '+49 2841 201-942',
            ),
        );
    }

    public function scopeOrderByOpeningState($query): Builder
    {
        $driver = $query->getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            return $query->orderByRaw("
            CASE current_opening_state
                WHEN 'open' THEN 1
                WHEN 'closed' THEN 2
                WHEN 'unknown' THEN 3
                ELSE 4
            END
        ");
        }

        // MariaDB/MySQL
        return $query->orderByRaw("FIELD(current_opening_state, 'open', 'closed', 'unknown')");
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('current_opening_state', self::OPEN);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('current_opening_state', self::CLOSED);
    }

    public static function openingStateFromString($openingState): string
    {
        switch ($openingState) {
            case ParkingArea::OPEN:
                return ParkingArea::OPEN;
            case ParkingArea::CLOSED:
                return ParkingArea::CLOSED;
            case ParkingArea::UNKNOWN:
                return ParkingArea::UNKNOWN;
        }

        switch ($openingState) {
            case 'Geöffnet':
                return ParkingArea::OPEN;
            case 'Geschlossen':
                return ParkingArea::CLOSED;
            case 'Unbekannt':
                return ParkingArea::UNKNOWN;
            default:
                return ParkingArea::UNKNOWN;
        }
    }

    public static function createSlug($name): string
    {
        return Str::slug($name, '-');
    }

    protected static function newFactory(): ParkingAreaFactory
    {
        return ParkingAreaFactory::new();
    }
}

<?php

namespace Modules\Fuel\Models;

use App\Models\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Fuel\Database\Factories\FuelStationFactory;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FuelStation',
    description: 'One station within Moers. Prices are milli-euro per litre. Only open stations with a price contribute to an average.',
    required: ['id', 'name', 'brand', 'street', 'house_number', 'post_code', 'city', 'latitude', 'longitude', 'is_open', 'e5', 'e10', 'diesel'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'brand', type: 'string', nullable: true),
        new OA\Property(property: 'street', type: 'string'),
        new OA\Property(property: 'house_number', type: 'string', nullable: true),
        new OA\Property(property: 'post_code', type: 'string'),
        new OA\Property(property: 'city', type: 'string'),
        new OA\Property(property: 'latitude', type: 'number'),
        new OA\Property(property: 'longitude', type: 'number'),
        new OA\Property(property: 'is_open', type: 'boolean'),
        new OA\Property(property: 'e5', type: 'integer', minimum: 1, nullable: true),
        new OA\Property(property: 'e10', type: 'integer', minimum: 1, nullable: true),
        new OA\Property(property: 'diesel', type: 'integer', minimum: 1, nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FuelSource',
    required: ['name', 'url', 'license'],
    properties: [
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
        new OA\Property(property: 'license', type: 'string'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FuelHour',
    description: 'Lowest comparable hourly mean for this weekday in Europe/Berlin.',
    required: ['weekday', 'hour', 'price', 'weeks'],
    properties: [
        new OA\Property(property: 'weekday', description: 'Monday is 1.', type: 'integer', maximum: 7, minimum: 1),
        new OA\Property(property: 'hour', type: 'integer', maximum: 23, minimum: 0),
        new OA\Property(property: 'price', type: 'integer', minimum: 1),
        new OA\Property(property: 'weeks', type: 'integer', maximum: 8, minimum: 4),
    ],
    type: 'object',
)]
class FuelStation extends Model
{
    use HasFactory;

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'immutable_datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(FuelReading::class, 'station_id');
    }

    protected static function newFactory(): FuelStationFactory
    {
        return FuelStationFactory::new();
    }
}

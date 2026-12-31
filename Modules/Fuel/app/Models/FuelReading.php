<?php

namespace Modules\Fuel\Models;

use App\Models\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Fuel\Database\Factories\FuelReadingFactory;

class FuelReading extends Model
{
    use HasFactory;

    public const GRADES = ['e5', 'e10', 'diesel'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'observed_at' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'is_open' => 'boolean',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(FuelStation::class, 'station_id');
    }

    public static function milliEuro(mixed $value): ?int
    {
        if (! is_numeric($value) || $value <= 0 || $value > 32.767) {
            return null;
        }

        return (int) round((float) $value * 1000) ?: null;
    }

    protected static function newFactory(): FuelReadingFactory
    {
        return FuelReadingFactory::new();
    }
}

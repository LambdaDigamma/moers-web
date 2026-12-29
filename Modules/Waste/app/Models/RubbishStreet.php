<?php

namespace Modules\Waste\Models;

use App\Models\Model;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use Modules\Waste\Database\Factories\RubbishStreetFactory;
use Modules\Waste\Enums\WasteType;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RubbishStreet',
    required: ['id', 'name', 'residual_tour', 'organic_tour', 'paper_tour', 'plastic_tour', 'cuttings_tour', 'year'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'street_addition', type: 'string', nullable: true),
        new OA\Property(property: 'residual_tour', type: 'integer'),
        new OA\Property(property: 'organic_tour', type: 'integer'),
        new OA\Property(property: 'paper_tour', type: 'integer'),
        new OA\Property(property: 'plastic_tour', type: 'integer'),
        new OA\Property(property: 'cuttings_tour', type: 'integer'),
        new OA\Property(property: 'year', type: 'integer'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
class RubbishStreet extends Model
{
    use BelongsToOrganisation;
    use HasFactory;

    protected $hidden = ['annual_tours'];

    public $casts = [
        'annual_tours' => 'array',
        'year' => 'integer',
    ];

    protected static function newFactory(): RubbishStreetFactory
    {
        return RubbishStreetFactory::new();
    }

    /** Keep one public street ID and expose the routes for the local calendar year. */
    public function toArray(): array
    {
        $street = parent::toArray();
        $year = now('Europe/Berlin')->year;

        $tours = $this->annual_tours["year_{$year}"] ?? null;
        if ($tours !== null) {
            $street['year'] = $year;
            foreach (WasteType::cases() as $type) {
                $street[$type->value.'_tour'] = $tours[$type->value];
            }
        }

        return $street;
    }

    /** @return Collection<int, RubbishPickupItem> */
    public function pickupItems(): Collection
    {
        $pickups = collect();
        $annualTours = $this->annual_tours;
        $types = WasteType::cases();

        foreach (RubbishScheduleItem::upcoming()->orderBy('date')->get() as $day) {
            $year = 'year_'.substr($day->date, 0, 4);
            if ($annualTours !== null && ! isset($annualTours[$year])) {
                continue;
            }

            foreach ($types as $type) {
                $tour = $annualTours === null
                    ? $this->{$type->value.'_tour'}
                    : $annualTours[$year][$type->value];

                if ($day->{$type->value.'_tours'}->contains($tour)) {
                    $pickups->push(new RubbishPickupItem(['date' => $day->date, 'type' => $type->value]));
                }
            }
        }

        return $pickups;
    }

    public function scopeCurrent(Builder $query): Builder
    {
        $year = now('Europe/Berlin')->year;

        return $query->where(fn (Builder $years) => $years
            ->where('year', $year)
            ->orWhereNotNull("annual_tours->year_{$year}"));
    }
}

<?php

namespace Modules\Waste\Models;

use App\Models\Model;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use Modules\Waste\Database\Factories\RubbishStreetFactory;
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

    public $casts = [
        'year' => 'integer',
    ];

    protected static function newFactory(): RubbishStreetFactory
    {
        return RubbishStreetFactory::new();
    }

    public function pickupItems()
    {
        $items = RubbishScheduleItem::upcoming()->get();

        $residual_tour = $this->residual_tour;
        $organic_tour = $this->organic_tour;
        $paper_tour = $this->paper_tour;
        $plastic_tour = $this->plastic_tour;
        $cuttings_tour = $this->cuttings_tour;

        $residual = $items->filter(function ($item) use ($residual_tour) {
            return $item->residual_tours->contains($residual_tour);
        })->map(function ($item) {
            return new RubbishPickupItem(['date' => $item->date, 'type' => 'residual']);
        });

        $organic = $items->filter(function ($item) use ($organic_tour) {
            return $item->organic_tours->contains($organic_tour);
        })->map(function ($item) {
            return new RubbishPickupItem(['date' => $item->date, 'type' => 'organic']);
        });

        $paper = $items->filter(function ($item) use ($paper_tour) {
            return $item->paper_tours->contains($paper_tour);
        })->map(function ($item) {
            return new RubbishPickupItem(['date' => $item->date, 'type' => 'paper']);
        });

        $plastic = $items->filter(function ($item) use ($plastic_tour) {
            return $item->plastic_tours->contains($plastic_tour);
        })->map(function ($item) {
            return new RubbishPickupItem(['date' => $item->date, 'type' => 'plastic']);
        });

        $cuttings = $items->filter(function ($item) use ($cuttings_tour) {
            return $item->cuttings_tours->contains($cuttings_tour);
        })->map(function ($item) {
            return new RubbishPickupItem(['date' => $item->date, 'type' => 'cuttings']);
        });

        $pickupItems = collect();
        $pickupItems = $pickupItems->merge($residual);
        $pickupItems = $pickupItems->merge($organic);
        $pickupItems = $pickupItems->merge($paper);
        $pickupItems = $pickupItems->merge($plastic);
        $pickupItems = $pickupItems->merge($cuttings);

        return $pickupItems->sortBy('date')->values();
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('year', '=', Carbon::now()->year);
    }
}

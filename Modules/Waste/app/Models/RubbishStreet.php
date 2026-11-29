<?php

namespace Modules\Waste\Models;

use App\Models\Model;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;
use Modules\Waste\Database\Factories\RubbishStreetFactory;

class RubbishStreet extends Model
{
    use HasFactory;

    public $casts = [
        'year' => 'integer',
    ];

    protected static function newFactory(): RubbishStreetFactory
    {
        return RubbishStreetFactory::new();
    }

    /**
     * @return Collection<int, RubbishPickupItem>
     */
    public function pickupItems(): Collection
    {
        $items = RubbishScheduleItem::upcoming()->get();
        $pickupItems = collect();
        $tours = [
            'residual' => $this->residual_tour,
            'organic' => $this->organic_tour,
            'paper' => $this->paper_tour,
            'plastic' => $this->plastic_tour,
            'cuttings' => $this->cuttings_tour,
        ];

        foreach ($tours as $type => $tour) {
            foreach ($items as $item) {
                if ($item->getAttribute("{$type}_tours")->contains($tour)) {
                    $pickupItems->push(new RubbishPickupItem([
                        'date' => $item->date,
                        'type' => $type,
                    ]));
                }
            }
        }

        return $pickupItems->sortBy('date')->values();
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        $operator = config('database.default') === 'pgsql' ? 'ilike' : 'like';

        return $query->where(function (Builder $query) use ($search, $operator): void {
            foreach ($this->searchVariants($search) as $variant) {
                $query->orWhere('name', $operator, '%'.$variant.'%');
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function searchVariants(string $search): array
    {
        $variants = [$search];
        $replacements = [
            'ae' => 'ä',
            'oe' => 'ö',
            'ue' => 'ü',
            'ss' => 'ß',
            'ä' => 'ae',
            'ö' => 'oe',
            'ü' => 'ue',
            'ß' => 'ss',
        ];

        foreach ($replacements as $from => $to) {
            foreach ($variants as $variant) {
                $variants[] = str_ireplace($from, $to, $variant);
            }
        }

        return array_values(array_unique(array_filter($variants)));
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('year', '=', Carbon::now()->year);
    }
}

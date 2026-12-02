<?php

namespace Modules\Waste\Imports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Management\Models\Organisation;
use Modules\Waste\Models\RubbishStreet;

/**
 * Reads the street register into waste streets, all owned by the given organisation (the city).
 */
class WasteStreetsImport implements ToModel, WithCustomCsvSettings, WithHeadingRow
{
    public function __construct(private readonly Organisation $owner) {}

    public function model(array $row): RubbishStreet
    {
        return new RubbishStreet([
            'id' => $row['id'],
            'name' => $row['name'],
            'street_addition' => $row['zusatz'],
            'residual_tour' => $row['restabfall'],
            'organic_tour' => $row['biotonne'],
            'paper_tour' => $row['papiertonne'],
            'plastic_tour' => $row['gelber_sack'],
            'cuttings_tour' => $row['gruenschnitt'],
            'year' => Carbon::now()->year,
            'organisation_id' => $this->owner->id,
        ]);
    }

    public function getCsvSettings(): array
    {
        return [
            'delimiter' => ';',
        ];
    }
}

<?php

namespace Modules\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Management\Models\Organisation;

/**
 * Writes the values of a global set directly, without validation. Use GlobalVariables to save
 * them the way the editor does.
 *
 * @extends Factory<GlobalSetVariables>
 */
class GlobalSetVariablesFactory extends Factory
{
    protected $model = GlobalSetVariables::class;

    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'handle' => 'app_screens',
            'locale' => 'de',
            'data' => [],
            'version' => 1,
        ];
    }
}

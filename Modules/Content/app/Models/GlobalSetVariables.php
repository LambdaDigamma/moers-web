<?php

namespace Modules\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Content\Database\Factories\GlobalSetVariablesFactory;
use Modules\Management\Models\Concerns\BelongsToOrganisation;

/**
 * The values of a global set for one organisation and site (`locale`). Write through
 * GlobalVariables, which validates the values and checks `version`.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $handle
 * @property string $locale
 * @property array<string, mixed> $data
 * @property int $version
 */
class GlobalSetVariables extends Model
{
    /** @use HasFactory<GlobalSetVariablesFactory> */
    use BelongsToOrganisation, HasFactory;

    protected $fillable = ['organisation_id', 'handle', 'locale', 'data', 'version'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'version' => 'integer',
        ];
    }

    protected static function newFactory(): GlobalSetVariablesFactory
    {
        return GlobalSetVariablesFactory::new();
    }
}

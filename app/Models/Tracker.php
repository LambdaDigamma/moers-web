<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Tracker',
    required: ['id', 'device_id', 'is_enabled'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'device_id', type: 'string'),
        new OA\Property(property: 'name', type: 'string', nullable: true),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'is_enabled', type: 'boolean'),
        new OA\Property(property: 'type', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
class Tracker extends Model
{
    use BelongsToOrganisation;
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'is_enabled' => 'boolean',
    ];
}

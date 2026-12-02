<?php

namespace Modules\Waste\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Jenssegers\Model\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RubbishPickupItem',
    required: ['date', 'type'],
    properties: [
        new OA\Property(property: 'date', type: 'string', description: 'The day of the pickup.'),
        new OA\Property(property: 'type', type: 'string', enum: ['residual', 'organic', 'paper', 'plastic', 'cuttings']),
    ],
    type: 'object',
)]
class RubbishPickupItem extends Model
{
    use HasFactory;
}

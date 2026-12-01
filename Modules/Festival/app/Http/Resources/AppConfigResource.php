<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * The resource is the platform's `festival.app_update` config.
 */
#[OA\Schema(
    schema: 'AppConfig',
    description: 'Settings the app reads at launch.',
    required: ['force_update', 'enable_closing'],
    properties: [
        new OA\Property(property: 'force_update', description: 'This app version must be updated before it can be used.', type: 'boolean'),
        new OA\Property(property: 'enable_closing', description: 'The update prompt can be dismissed.', type: 'boolean'),
    ],
    type: 'object',
)]
class AppConfigResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array{force_update: bool, enable_closing: bool}
     */
    public function toArray($request): array
    {
        return [
            'force_update' => (bool) ($this->resource['force_update'] ?? false),
            'enable_closing' => (bool) ($this->resource['enable_closing'] ?? false),
        ];
    }
}

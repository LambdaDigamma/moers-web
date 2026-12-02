<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * The resource is the layer's key.
 */
#[OA\Schema(
    schema: 'MapLayer',
    description: 'A layer of the festival ground map, as a GeoJSON FeatureCollection file. Clients draw the layers they know by key and skip the others.',
    required: ['key', 'url'],
    properties: [
        new OA\Property(property: 'key', description: 'Which layer this is, such as `stages` or `toilets`.', type: 'string', example: 'stages'),
        new OA\Property(property: 'url', description: 'The GeoJSON file (`application/geo+json`).', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
class MapLayerResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array{key: string, url: string}
     */
    public function toArray($request): array
    {
        return [
            'key' => $this->resource,
            'url' => url("fgd/{$this->resource}.geojson"),
        ];
    }
}

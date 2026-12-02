<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Locations\Models\Location;
use OpenApi\Attributes as OA;

/**
 * @mixin Location
 */
#[OA\Schema(
    schema: 'Venue',
    description: 'A place where festival events happen.',
    required: ['id', 'name', 'street_name', 'street_number', 'address_addition', 'postal_code', 'postal_town', 'coordinate'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'street_name', type: 'string', nullable: true),
        new OA\Property(property: 'street_number', type: 'string', nullable: true),
        new OA\Property(property: 'address_addition', type: 'string', nullable: true),
        new OA\Property(property: 'postal_code', type: 'string', nullable: true),
        new OA\Property(property: 'postal_town', type: 'string', nullable: true),
        new OA\Property(property: 'coordinate', ref: '#/components/schemas/Coordinate'),
        new OA\Property(property: 'image', ref: '#/components/schemas/Image', description: 'Left out when the venue has no picture.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Coordinate',
    description: 'A WGS 84 position.',
    required: ['latitude', 'longitude'],
    properties: [
        new OA\Property(property: 'latitude', type: 'number', format: 'double'),
        new OA\Property(property: 'longitude', type: 'number', format: 'double'),
    ],
    type: 'object',
)]
class VenueResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => (string) $this->name,
            'street_name' => $this->nonEmpty($this->street_name),
            'street_number' => $this->nonEmpty($this->street_number),
            'address_addition' => $this->nonEmpty($this->address_addition),
            'postal_code' => $this->nonEmpty($this->postalcode),
            'postal_town' => $this->nonEmpty($this->postal_town),
            'coordinate' => ['latitude' => (float) $this->lat, 'longitude' => (float) $this->lng],
            'image' => $this->whenNotNull(ImageResource::fromMedia($this->getFirstMedia(Location::HEADER_MEDIA_COLLECTION))),
        ];
    }

    private function nonEmpty(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}

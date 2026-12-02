<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Stream',
    description: 'The festival livestream.',
    required: ['url', 'starts_at', 'event_ids'],
    properties: [
        new OA\Property(property: 'url', description: 'The HLS playlist; null while no stream is planned.', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'event_ids', description: 'The events the stream shows, in order.', type: 'array', items: new OA\Items(type: 'integer')),
    ],
    type: 'object',
)]
class StreamResource extends JsonResource
{
    /**
     * @param  list<int>  $eventIds
     */
    public function __construct(private readonly ?string $url, private readonly ?Carbon $startsAt, private readonly array $eventIds)
    {
        parent::__construct(null);
    }

    /**
     * @param  Request  $request
     * @return array{url: string|null, starts_at: string|null, event_ids: list<int>}
     */
    public function toArray($request): array
    {
        return [
            'url' => $this->url,
            'starts_at' => $this->startsAt?->toIso8601ZuluString(),
            'event_ids' => $this->eventIds,
        ];
    }
}

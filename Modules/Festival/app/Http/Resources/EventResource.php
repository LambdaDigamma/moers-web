<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Events\Models\Event;
use Modules\Festival\Content\ContentBlocks;
use OpenApi\Attributes as OA;

/**
 * @mixin Event
 */
#[OA\Schema(
    schema: 'Event',
    description: 'A concert, performance or other event of the festival.',
    required: ['id', 'title', 'start_date', 'end_date', 'schedule_display', 'open_end', 'artists', 'venue_id', 'url', 'body'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'start_date', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'end_date', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(
            property: 'schedule_display',
            description: 'What of the start date to show: `date_time`, only the `date` (time not announced yet), or nothing (`hidden`).',
            type: 'string',
            enum: ['date_time', 'date', 'hidden'],
        ),
        new OA\Property(property: 'open_end', description: 'The end date is only an estimate.', type: 'boolean'),
        new OA\Property(property: 'artists', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'venue_id', description: 'Null until the event is scheduled.', type: 'integer', nullable: true),
        new OA\Property(property: 'image', ref: '#/components/schemas/Image', description: 'Left out when the event has no picture.'),
        new OA\Property(property: 'url', description: 'Where to read more about the event: its own link, otherwise its page on the festival website.', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'body', type: 'array', items: new OA\Items(ref: '#/components/schemas/ContentBlock')),
    ],
    type: 'object',
)]
class EventResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $artists = $this->extras?->get('lineup');

        return [
            'id' => $this->id,
            'title' => (string) $this->name,
            'start_date' => $this->start_date?->toIso8601ZuluString(),
            'end_date' => $this->end_date?->toIso8601ZuluString(),
            'schedule_display' => $this->scheduleDisplayMode()->value,
            'open_end' => (bool) $this->extras?->get('open_end', false),
            'artists' => is_array($artists) ? array_values(array_filter($artists, 'is_string')) : [],
            'venue_id' => $this->announcesVenue() ? $this->place_id : null,
            'image' => $this->whenNotNull(ImageResource::fromMedia($this->getFirstMedia(Event::HEADER_MEDIA_COLLECTION))),
            'url' => $this->url ?: $this->page?->publicUrl(),
            'body' => ContentBlocks::forPage($this->page),
        ];
    }
}

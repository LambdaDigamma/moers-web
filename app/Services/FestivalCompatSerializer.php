<?php

namespace App\Services;

use App\Models\Page;
use Modules\Events\Enums\ScheduleDisplay;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use OpenApi\Attributes as OA;
use stdClass;

/**
 * Serializes models into the legacy payloads of the moers festival app. The OpenAPI schemas
 * below describe those payloads; they are model dumps, so further properties may appear.
 */
#[OA\Schema(
    schema: 'FestivalMedia',
    required: ['id', 'uuid', 'collection_name', 'file_name', 'mime_type', 'full_url'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'model_type', type: 'string'),
        new OA\Property(property: 'model_id', type: 'integer'),
        new OA\Property(property: 'uuid', type: 'string'),
        new OA\Property(property: 'collection_name', type: 'string'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'file_name', type: 'string'),
        new OA\Property(property: 'mime_type', type: 'string'),
        new OA\Property(property: 'disk', type: 'string'),
        new OA\Property(property: 'conversions_disk', type: 'string'),
        new OA\Property(property: 'size', type: 'integer'),
        new OA\Property(property: 'manipulations', description: 'Media library manipulations.'),
        new OA\Property(property: 'custom_properties', description: 'Media library custom properties.'),
        new OA\Property(property: 'alt', type: 'string', nullable: true),
        new OA\Property(property: 'credits', type: 'string', nullable: true),
        new OA\Property(property: 'caption', type: 'string', nullable: true),
        new OA\Property(property: 'generated_conversions', description: 'Whether each conversion was generated, by conversion name.'),
        new OA\Property(property: 'responsive_images', description: 'Responsive image variants, by conversion name.'),
        new OA\Property(property: 'order_column', type: 'integer'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'srcset', type: 'string'),
        new OA\Property(property: 'full_url', type: 'string', format: 'uri'),
        new OA\Property(property: 'responsive_width', type: 'integer', nullable: true),
        new OA\Property(property: 'responsive_height', type: 'integer', nullable: true),
        new OA\Property(property: 'preview_url', type: 'string'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalMediaCollections',
    description: 'Media by collection name; an empty list when the model has no media.',
    anyOf: [
        new OA\Schema(type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalMedia'))),
        new OA\Schema(type: 'array', maxItems: 0, items: new OA\Items(ref: '#/components/schemas/FestivalMedia')),
    ],
)]
#[OA\Schema(
    schema: 'FestivalEvent',
    required: ['id', 'name', 'start_date', 'extras', 'collection', 'media_collections'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'slug', type: 'string', nullable: true),
        new OA\Property(property: 'start_date', type: 'string', nullable: true),
        new OA\Property(property: 'end_date', type: 'string', nullable: true),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'page_id', type: 'integer', nullable: true),
        new OA\Property(property: 'url', type: 'string', nullable: true),
        new OA\Property(property: 'category', type: 'string', nullable: true),
        new OA\Property(property: 'organisation_id', type: 'integer', nullable: true),
        new OA\Property(property: 'place_id', type: 'integer', nullable: true),
        new OA\Property(property: 'parent_event_id', type: 'integer', nullable: true),
        new OA\Property(property: 'platform_id', type: 'integer', nullable: true),
        new OA\Property(
            property: 'extras',
            properties: [
                new OA\Property(property: 'external_id', type: 'integer'),
                new OA\Property(property: 'lineup', type: 'array', items: new OA\Items(description: 'A lineup entry.')),
                new OA\Property(property: 'collection', type: 'string', description: 'The legacy collection name, e.g. `festival26`.'),
                new OA\Property(property: 'open_end', type: 'boolean'),
                new OA\Property(property: 'sametime', description: 'Events at the same time, if any.', nullable: true),
                new OA\Property(property: 'do_not_modify', type: 'boolean'),
                new OA\Property(property: 'schedule_display', type: 'string', enum: ['hidden', 'date', 'date_time']),
                new OA\Property(property: 'is_preview', type: 'boolean'),
            ],
            type: 'object',
        ),
        new OA\Property(property: 'scheduled_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'cancelled_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'archived_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'attendance_mode', type: 'string', nullable: true),
        new OA\Property(property: 'duration', type: 'integer', nullable: true),
        new OA\Property(property: 'is_online', type: 'boolean'),
        new OA\Property(property: 'collection', type: 'string', nullable: true, description: 'The legacy collection name, e.g. `festival26`.'),
        new OA\Property(property: 'artists', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'is_multi_day', type: 'boolean'),
        new OA\Property(property: 'page', ref: '#/components/schemas/FestivalPage', nullable: true),
        new OA\Property(property: 'place', ref: '#/components/schemas/FestivalPlace', nullable: true),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalMedia')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/FestivalMediaCollections'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalPlace',
    required: ['id', 'name', 'lat', 'lng', 'tags', 'media_collections'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'lat', type: 'number'),
        new OA\Property(property: 'lng', type: 'number'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'street_name', type: 'string', nullable: true),
        new OA\Property(property: 'street_number', type: 'string', nullable: true),
        new OA\Property(property: 'address_addition', type: 'string', nullable: true),
        new OA\Property(property: 'postalcode', type: 'string', nullable: true),
        new OA\Property(property: 'postal_town', type: 'string', nullable: true),
        new OA\Property(property: 'country_code', type: 'string', nullable: true),
        new OA\Property(property: 'opening_hours', description: 'Opening hours, if known.', nullable: true),
        new OA\Property(property: 'tags', type: 'string', description: 'Comma-separated tags.'),
        new OA\Property(property: 'url', type: 'string', nullable: true),
        new OA\Property(property: 'phone', type: 'string', nullable: true),
        new OA\Property(property: 'extras', type: 'string', nullable: true, description: 'JSON-encoded extras.'),
        new OA\Property(property: 'validated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'events', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalEvent')),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalMedia')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/FestivalMediaCollections'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalPage',
    required: ['id', 'title', 'slug', 'blocks'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'slug', type: 'string', nullable: true),
        new OA\Property(property: 'summary', type: 'string', nullable: true),
        new OA\Property(property: 'keywords', type: 'string', nullable: true),
        new OA\Property(property: 'page_template_id', type: 'integer', nullable: true),
        new OA\Property(property: 'creator_id', type: 'integer', nullable: true),
        new OA\Property(property: 'extras', description: 'Free-form extra attributes.', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'archived_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'full_slug', type: 'string'),
        new OA\Property(property: 'resource_url', type: 'string'),
        new OA\Property(property: 'blocks', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPageBlock')),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalMedia')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/FestivalMediaCollections'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalPageBlock',
    required: ['id', 'page_id', 'type', 'data', 'order'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'page_id', type: 'integer'),
        new OA\Property(property: 'type', type: 'string'),
        new OA\Property(property: 'data', description: 'Block data; its shape depends on `type`.'),
        new OA\Property(property: 'parent_id', type: 'integer', nullable: true),
        new OA\Property(property: 'slot', type: 'string', nullable: true),
        new OA\Property(property: 'order', type: 'integer', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'expired_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'hidden_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'children', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPageBlock')),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalMedia')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/FestivalMediaCollections'),
        new OA\Property(property: 'slots', description: 'Child blocks by slot name.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalPost',
    required: ['id', 'title', 'media_collections'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'summary', type: 'string', nullable: true),
        new OA\Property(property: 'slug', type: 'string', nullable: true),
        new OA\Property(property: 'page_id', type: 'integer', nullable: true),
        new OA\Property(property: 'external_href', type: 'string', nullable: true),
        new OA\Property(property: 'extras', description: 'Free-form extra attributes.', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'archived_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'cta', type: 'string', nullable: true),
        new OA\Property(
            property: 'publication',
            description: 'Present when the post is listed through a feed.',
            properties: [
                new OA\Property(property: 'feed_id', type: 'integer'),
                new OA\Property(property: 'post_id', type: 'integer'),
                new OA\Property(property: 'order', type: 'integer', nullable: true),
                new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
            ],
            type: 'object',
        ),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalMedia')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/FestivalMediaCollections'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginationLinks',
    required: ['first', 'last', 'prev', 'next'],
    properties: [
        new OA\Property(property: 'first', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'last', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'prev', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'next', type: 'string', format: 'uri', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginationMeta',
    required: ['current_page', 'last_page', 'path', 'per_page', 'total'],
    properties: [
        new OA\Property(property: 'current_page', type: 'integer'),
        new OA\Property(property: 'from', type: 'integer', nullable: true),
        new OA\Property(property: 'last_page', type: 'integer'),
        new OA\Property(
            property: 'links',
            type: 'array',
            items: new OA\Items(
                properties: [
                    new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
                    new OA\Property(property: 'label', type: 'string'),
                    new OA\Property(property: 'page', type: 'integer', nullable: true),
                    new OA\Property(property: 'active', type: 'boolean'),
                ],
                type: 'object',
            ),
        ),
        new OA\Property(property: 'path', type: 'string', format: 'uri'),
        new OA\Property(property: 'per_page', type: 'integer'),
        new OA\Property(property: 'to', type: 'integer', nullable: true),
        new OA\Property(property: 'total', type: 'integer'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalEventPage',
    required: ['header', 'event', 'page', 'place'],
    properties: [
        new OA\Property(property: 'header', ref: '#/components/schemas/FestivalMedia', description: 'The header image of the page or event, or a placeholder.'),
        new OA\Property(property: 'event', ref: '#/components/schemas/FestivalEvent', description: 'The event without its page and place.'),
        new OA\Property(property: 'page', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/FestivalPage')]),
        new OA\Property(property: 'place', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/FestivalPlace')]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalFeed',
    required: ['id', 'name', 'identifier'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'identifier', type: 'string', nullable: true),
        new OA\Property(property: 'extras', description: 'Free-form extra attributes.', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'posts', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalPost')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'IosAppUpdate',
    required: ['force_update', 'enable_closing'],
    properties: [
        new OA\Property(property: 'force_update', type: 'boolean'),
        new OA\Property(property: 'enable_closing', type: 'boolean', description: 'Whether the update prompt can be dismissed.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FestivalStream',
    required: ['start_date', 'url', 'failure_title', 'failure_description', 'events'],
    properties: [
        new OA\Property(property: 'start_date', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'failure_title', type: 'string', nullable: true),
        new OA\Property(property: 'failure_description', type: 'string', nullable: true),
        new OA\Property(property: 'events', type: 'array', items: new OA\Items(ref: '#/components/schemas/FestivalEvent')),
    ],
    type: 'object',
)]
class FestivalCompatSerializer
{
    public function event(Event $event): array
    {
        return $this->eventFromArray($event->toArray());
    }

    public function place(Location $location): array
    {
        return $this->placeFromArray($location->toArray());
    }

    public function page(Page $page): array
    {
        return $page->toArray();
    }

    public function headerForEvent(Event $event): array
    {
        $pageHeader = $event->page?->getFirstMedia('header');

        if ($pageHeader !== null) {
            return $pageHeader->toArray();
        }

        $eventHeader = $event->getFirstMedia('header');

        if ($eventHeader !== null) {
            return $eventHeader->toArray();
        }

        return $this->defaultHeader();
    }

    public function legacyCollectionName(?string $collection): ?string
    {
        if ($collection === null) {
            return null;
        }

        if (preg_match('/^moers-festival-(\d{4})$/', $collection, $matches) === 1) {
            return 'festival'.substr($matches[1], -2);
        }

        return $collection;
    }

    public function eventFromArray(array $payload): array
    {
        $legacyCollection = $this->legacyCollectionName($payload['collection'] ?? null);

        if (array_key_exists('collection', $payload)) {
            $payload['collection'] = $legacyCollection;
        }

        $extras = $payload['extras'] ?? [];

        if (is_string($extras)) {
            $extras = json_decode($extras, true) ?? [];
        }

        if (is_array($extras) && $legacyCollection !== null) {
            $extras['collection'] = $legacyCollection;
        }

        if (is_array($extras)) {
            $extras['schedule_display'] = ScheduleDisplay::fromValue(
                is_string($extras['schedule_display'] ?? null) ? $extras['schedule_display'] : null,
                legacyPreview: (bool) ($extras['is_preview'] ?? false),
            )->value;
        }

        $payload['extras'] = $extras;

        if (array_key_exists('place', $payload) && is_array($payload['place'])) {
            $payload['place'] = $this->placeFromArray($payload['place']);
        }

        if (! array_key_exists('media_collections', $payload)) {
            $payload['media_collections'] = [];
        }

        return $payload;
    }

    public function placeFromArray(array $payload): array
    {
        $payload['tags'] = $this->normalizeTags($payload['tags'] ?? '');

        if (array_key_exists('extras', $payload) && is_array($payload['extras'])) {
            $payload['extras'] = json_encode($payload['extras']);
        }

        if (array_key_exists('events', $payload) && is_array($payload['events'])) {
            $payload['events'] = collect($payload['events'])
                ->map(fn (array $event) => $this->eventFromArray($event))
                ->values()
                ->all();
        }

        return $payload;
    }

    private function normalizeTags(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_array($value)) {
            return collect($value)
                ->flatten()
                ->filter(fn ($tag) => is_string($tag) && $tag !== '')
                ->implode(', ');
        }

        return '';
    }

    private function defaultHeader(): array
    {
        $url = rtrim(config('app.url'), '/').'/img/band-platzhalter.png';

        return [
            'id' => 0,
            'model_type' => Page::class,
            'model_id' => 0,
            'uuid' => '9CB4504B-5BE7-4453-B4B5-23A5294AC5A5',
            'collection_name' => 'header',
            'name' => 'band-platzhalter.png',
            'file_name' => 'band-platzhalter.png',
            'mime_type' => 'image/jpeg',
            'disk' => 'media',
            'conversions_disk' => 'media',
            'size' => 40000,
            'manipulations' => [],
            'custom_properties' => [
                'custom_headers' => [],
            ],
            'alt' => '',
            'credits' => '',
            'caption' => '',
            'generated_conversions' => [
                'opengraph' => false,
                'thumbnail' => false,
                'preview' => false,
            ],
            'responsive_images' => new stdClass,
            'order_column' => 0,
            'created_at' => '2022-05-03T15:26:58.000000Z',
            'updated_at' => '2022-05-03T15:26:59.000000Z',
            'srcset' => '',
            'full_url' => $url,
            'responsive_width' => 1200,
            'responsive_height' => 794,
            'preview_url' => $url,
        ];
    }
}

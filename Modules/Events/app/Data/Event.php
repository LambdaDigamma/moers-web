<?php

namespace Modules\Events\Data;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Modules\Events\Models\Event as EventModel;
use OpenApi\Attributes as OA;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

#[OA\Schema(
    schema: 'Event',
    required: ['id', 'name', 'scheduleDisplay', 'showsDateComponent', 'showsTimeComponent', 'isOnline', 'isMultiDay', 'artists'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'startDate', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'endDate', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'excerpt', type: 'string', nullable: true),
        new OA\Property(property: 'teaser', type: 'string', nullable: true),
        new OA\Property(property: 'subtitle', type: 'string', nullable: true),
        new OA\Property(property: 'pageId', type: 'integer', nullable: true),
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'calendarUrl', type: 'string', description: 'An iCalendar `data:` URL for the event.', nullable: true),
        new OA\Property(property: 'scheduleDisplay', type: 'string', enum: ['hidden', 'date', 'date_time']),
        new OA\Property(property: 'showsDateComponent', type: 'boolean'),
        new OA\Property(property: 'showsTimeComponent', type: 'boolean'),
        new OA\Property(property: 'category', type: 'string', nullable: true),
        new OA\Property(property: 'collection', type: 'string', nullable: true),
        new OA\Property(property: 'attendanceMode', type: 'string', enum: ['offline', 'online', 'mixed', null], nullable: true),
        new OA\Property(property: 'isOnline', type: 'boolean'),
        new OA\Property(property: 'isMultiDay', type: 'boolean'),
        new OA\Property(property: 'artists', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'locationName', type: 'string', nullable: true),
        new OA\Property(property: 'street', type: 'string', nullable: true),
        new OA\Property(property: 'postcode', type: 'string', nullable: true),
        new OA\Property(property: 'city', type: 'string', nullable: true),
        new OA\Property(property: 'latitude', type: 'number', nullable: true),
        new OA\Property(property: 'longitude', type: 'number', nullable: true),
        new OA\Property(property: 'organisationName', type: 'string', nullable: true),
        new OA\Property(property: 'organisationSlug', type: 'string', nullable: true),
        new OA\Property(property: 'organisationLogoPath', type: 'string', nullable: true),
        new OA\Property(property: 'organizerStreet', type: 'string', nullable: true),
        new OA\Property(property: 'organizerPostcode', type: 'string', nullable: true),
        new OA\Property(property: 'organizerCity', type: 'string', nullable: true),
        new OA\Property(property: 'organizerPhone', type: 'string', nullable: true),
        new OA\Property(property: 'organizerEmail', type: 'string', nullable: true),
        new OA\Property(property: 'organizerWebsite', type: 'string', nullable: true),
        new OA\Property(property: 'headerImageUrl', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'createdAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updatedAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'publishedAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'cancelledAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'archivedAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deletedAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'subEvents', type: 'array', items: new OA\Items(ref: '#/components/schemas/Event'), nullable: true),
        new OA\Property(property: 'parentEvent', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/Event')]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'DataPaginationLink',
    required: ['url', 'label', 'active'],
    properties: [
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'label', type: 'string'),
        new OA\Property(property: 'page', type: 'integer', nullable: true),
        new OA\Property(property: 'active', type: 'boolean'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'DataPaginationMeta',
    required: ['current_page', 'last_page', 'path', 'per_page', 'total'],
    properties: [
        new OA\Property(property: 'current_page', type: 'integer'),
        new OA\Property(property: 'first_page_url', type: 'string', format: 'uri'),
        new OA\Property(property: 'from', type: 'integer', nullable: true),
        new OA\Property(property: 'last_page', type: 'integer'),
        new OA\Property(property: 'last_page_url', type: 'string', format: 'uri'),
        new OA\Property(property: 'next_page_url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'path', type: 'string', format: 'uri'),
        new OA\Property(property: 'per_page', type: 'integer'),
        new OA\Property(property: 'prev_page_url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'to', type: 'integer', nullable: true),
        new OA\Property(property: 'total', type: 'integer'),
    ],
    type: 'object',
)]
class Event extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?CarbonInterface $startDate,
        public ?CarbonInterface $endDate,
        public ?string $description,
        public ?string $excerpt,
        public ?string $teaser,
        public ?string $subtitle,
        public ?int $pageId,
        public ?string $url,
        public ?string $calendarUrl,
        public string $scheduleDisplay,
        public bool $showsDateComponent,
        public bool $showsTimeComponent,
        public ?string $category,
        public ?string $collection,
        public ?string $attendanceMode,
        public bool $isOnline,
        public bool $isMultiDay,
        public array $artists,
        public ?string $locationName,
        public ?string $street,
        public ?string $postcode,
        public ?string $city,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $organisationName,
        public ?string $organisationSlug,
        public ?string $organisationLogoPath,
        public ?string $organizerStreet,
        public ?string $organizerPostcode,
        public ?string $organizerCity,
        public ?string $organizerPhone,
        public ?string $organizerEmail,
        public ?string $organizerWebsite,
        public ?string $headerImageUrl,
        public ?CarbonInterface $createdAt,
        public ?CarbonInterface $updatedAt,
        public ?CarbonInterface $publishedAt,
        public ?CarbonInterface $cancelledAt,
        public ?CarbonInterface $archivedAt,
        public ?CarbonInterface $deletedAt,
        /** @var DataCollection<int, Event>|null */
        public ?DataCollection $subEvents = null,
        public ?self $parentEvent = null,
    ) {}

    public static function fromModel(EventModel $event, bool $includeRelations = true): self
    {
        $place = $event->place;
        $organisation = $event->organisation;
        $description = is_string($event->description) ? trim($event->description) : null;

        if ($description) {
            $description = preg_replace('/^((Inhalt|Vorlesen)\s+)+/im', '', $description);

            if ($event->name && Str::startsWith(Str::lower(trim($description)), Str::lower($event->name))) {
                $description = trim(substr(trim($description), strlen($event->name)));
            }

            $description = trim($description);
        }

        $teaser = $event->extras?->get('teaser');

        $subtitle = $event->extras?->get('subtitle');

        if ($subtitle === 'Inhalt' || $subtitle === 'Vorlesen') {
            $subtitle = null;
        }

        $scheduleDisplay = $event->scheduleDisplayMode();
        $startDate = $event->start_date;
        $endDate = $event->end_date;
        $latitude = $place?->lat !== null ? (float) $place->lat : null;
        $longitude = $place?->lng !== null ? (float) $place->lng : null;

        if ($latitude === null && is_numeric($event->extras?->get('latitude'))) {
            $latitude = (float) $event->extras?->get('latitude');
        }

        if ($longitude === null && is_numeric($event->extras?->get('longitude'))) {
            $longitude = (float) $event->extras?->get('longitude');
        }

        $calendarUrl = null;

        if ($startDate !== null && $scheduleDisplay->showsTimeComponent()) {
            $calendarUrl = $event->ics();
        }

        $subEvents = null;
        if ($includeRelations && $event->relationLoaded('subEvents')) {
            $subEvents = self::collect($event->subEvents->map(fn (EventModel $e) => self::fromModel($e, false)), DataCollection::class);
        }

        $parentEvent = null;
        if ($includeRelations && $event->relationLoaded('parentEvent') && $event->parentEvent) {
            $parentEvent = self::fromModel($event->parentEvent, false);
        }

        return new self(
            id: $event->id,
            name: $event->name,
            startDate: $startDate,
            endDate: $endDate,
            description: $description,
            excerpt: ($teaser ?: $description) ? Str::of(strip_tags($teaser ?: $description))->squish()->limit(180)->toString() : null,
            teaser: $teaser,
            subtitle: $subtitle,
            pageId: $event->page_id,
            url: $event->url,
            calendarUrl: $calendarUrl,
            scheduleDisplay: $scheduleDisplay->value,
            showsDateComponent: $scheduleDisplay->showsDateComponent(),
            showsTimeComponent: $scheduleDisplay->showsTimeComponent(),
            category: $event->category,
            collection: $event->collection,
            attendanceMode: $event->attendance_mode,
            isOnline: $event->is_online,
            isMultiDay: $event->is_multi_day,
            artists: $event->artists ?? [],
            locationName: $place?->name ?? $event->extras?->get('location'),
            street: $place?->street_name ?? $event->extras?->get('street'),
            postcode: $place?->postalcode ?? $event->extras?->get('postcode'),
            city: $place?->postal_town ?? $event->extras?->get('place'),
            latitude: $latitude,
            longitude: $longitude,
            organisationName: $organisation?->name ?? $event->extras?->get('organizer'),
            organisationSlug: $organisation?->slug,
            organisationLogoPath: $organisation?->logo_path,
            organizerStreet: $event->extras?->get('organizer_street'),
            organizerPostcode: $event->extras?->get('organizer_postcode'),
            organizerCity: $event->extras?->get('organizer_place'),
            organizerPhone: $event->extras?->get('organizer_phone'),
            organizerEmail: $event->extras?->get('organizer_email'),
            organizerWebsite: $event->extras?->get('organizer_website'),
            headerImageUrl: $event->getFirstMediaUrl(EventModel::HEADER_MEDIA_COLLECTION) ?: null,
            createdAt: $event->created_at,
            updatedAt: $event->updated_at,
            publishedAt: $event->published_at,
            cancelledAt: $event->cancelled_at,
            archivedAt: $event->archived_at,
            deletedAt: $event->deleted_at,
            subEvents: $subEvents,
            parentEvent: $parentEvent,
        );
    }
}

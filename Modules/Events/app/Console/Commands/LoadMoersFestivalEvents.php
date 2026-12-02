<?php

namespace Modules\Events\Console\Commands;

use App\Blocks\TipTapTextWithMedia;
use App\Festival\FestivalEdition;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Events\Actions\CreateMoersFestivalCollectionEvent;
use Modules\Events\Actions\CreateMoersFestivalOrganisationIfNeeded;
use Modules\Events\Enums\ScheduleDisplay;
use Modules\Events\Integrations\MoersFestival\MoersFestivalConnector;
use Modules\Events\Integrations\MoersFestival\Requests\GetEventsRequest;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Tiptap\Editor;

class LoadMoersFestivalEvents extends Command
{
    protected $description = 'Load events from moers festival website.';

    protected $signature = 'events:load-moers-festival-events
                            {--skip-previous-years : Skip importing festival events from years before the configured current collection}';

    private const string SOURCE_TIMEZONE = 'Europe/Berlin';

    private const string STORAGE_TIMEZONE = 'UTC';

    const bool SET_NEW_ELEMENTS_TO_PREVIEW = false;

    const bool OVERRIDE_PREVIEW = false;

    public function handle(): void
    {
        $skipPreviousYears = (bool) $this->option('skip-previous-years');
        $currentFestivalYear = $this->currentFestivalYear();

        $organisation = (new CreateMoersFestivalOrganisationIfNeeded)->execute();
        $this->createMoersFestivalEvents(
            skipPreviousYears: $skipPreviousYears,
            currentFestivalYear: $currentFestivalYear
        );

        $forge = new MoersFestivalConnector;
        $request = new GetEventsRequest(showPreview: true);

        $this->info('Loading events from Moers Festival API');

        $response = $forge->send($request);
        $events = $this->filterEventsForImport(
            events: $response->json(),
            skipPreviousYears: $skipPreviousYears,
            currentFestivalYear: $currentFestivalYear
        );

        $this->deleteRemovedEvents($events, $organisation);

        foreach ($events as $event) {

            $externalId = $event['id'];
            $parentEventIndex = (int) $event['event'];
            $year = $this->festivalYearFromParentEventIndex($parentEventIndex);

            $title = trim($event['title']);
            $subline = $event['subline'];
            $subline_en = $event['subline_en'];
            $standort = $event['standort'];

            if ($this::SET_NEW_ELEMENTS_TO_PREVIEW) {
                $time_start = Carbon::parse('2024-05-17 15:00:00', 'Europe/Berlin')->timezone('UTC');
                $time_end = null;
                $open_end = true;
            } else {
                $time_start = $event['time_start'];
                $time_end = $event['time_end'];
                $open_end = $event['open_end'];
            }

            $sametime = $event['sametime'];
            $media = $event['media'];
            $mediaUrl = 'https://www.moers-festival.de/media/'.$media;
            $besetzung = $event['besetzung'];
            $text = $event['text'];
            $text_en = $event['text_en'];
            $lastchanged = $event['lastchanged'];
            $url = $event['url_de'];
            $url_en = $event['url_en'];
            $standort_name = str($event['standort_name'])->trim()->toString();
            $standort_adresse = str($event['standort_adresse'])->trim()->toString();
            $standort_city = $event['standort_city'];
            $standort_plz = $event['standort_plz'];
            $standort_lng = $event['standort_lng'];
            $standort_lat = $event['standort_lat'];
            $preview = $event['preview'];

            if ($this::OVERRIDE_PREVIEW) {
                $preview = 0;
            }

            $event = Event::query()
                ->where('extras->external_id', '=', $externalId)
                ->where('organisation_id', '=', $organisation->id)
                ->withNotPublished()
                ->first();

            if (! $event) {
                $this->warn("Event '$title' not existing yet. Creating...");
                $event = Event::create([
                    'name' => $title,
                    'organisation_id' => $organisation->id,
                    'extras' => ['external_id' => $externalId],
                    'published_at' => now(),
                ]);
            }

            $doNotModify = $event->extras['do_not_modify'] ?? false;

            if ($doNotModify) {
                $this->warn("Event '$title' is marked as do_not_modify. Skipping...");

                continue;
            }

            $artists = collect(explode(PHP_EOL, str($besetzung)->trim()->toString()))
                ->flatMap(function ($line) {
                    // Split by comma NOT inside parentheses
                    return preg_split('/\s*,\s*(?![^(]*\))/', $line, -1, PREG_SPLIT_NO_EMPTY);
                })
                ->map(fn ($artist) => str($artist)->trim()->toString())
                ->filter()
                ->values()
                ->toArray();

            $externalPlaceId = intval($standort);

            $startDate = $this->parseFestivalDate($time_start);

            $event->name = $title;
            $event->start_date = $startDate;
            $event->end_date = $this->parseFestivalDate($time_end);
            $event->organisation_id = $organisation->id;
            $event->parent_event_id = (new CreateMoersFestivalCollectionEvent)->execute(year: $year)->id;

            if ($event->start_date != null && $event->end_date != null) {
                if ($event->start_date->gt($event->end_date)) {
                    $event->end_date = null;
                    Log::warning("Event '$title' has end date before start date. Setting end date to null.");
                    // todo: send telegram message
                }
            }

            $event->extras = [
                'external_id' => $externalId,
                'lineup' => $artists,
                'collection' => "moers-festival-$year",
                'open_end' => $open_end == 1,
                'sametime' => $sametime == '' ? null : intval($sametime),
                'do_not_modify' => false,
                'schedule_display' => $preview == 1 ? ScheduleDisplay::DATE->value : ScheduleDisplay::DATE_TIME->value,
                'is_preview' => $preview == 1,
            ];
            $event->updated_at = $lastchanged != null ? Carbon::parse($lastchanged, 'Europe/Berlin') : null;

            $existingHeader = $event->getFirstMedia('header');

            if ($existingHeader) {

                if ($existingHeader->file_name != $media) {

                    $this->warn('Media file name changed. Deleting existing header and loading new one.');

                    $existingHeader->delete();
                    $this->loadMedia($event, $mediaUrl);
                }

            } else {

                if ($media != '') {
                    $this->info("Loading header media '$mediaUrl'");
                    $this->loadMedia($event, $mediaUrl);
                } else {
                    $this->warn("No media found for event '$title'");
                }

            }

            $this->updatePage(
                event: $event,
                text: $text,
                text_en: $text_en,
                subline: $subline,
                subline_en: $subline_en,
                collection: "moers-festival-$year"
            );

            if ($externalPlaceId != 0) {
                $place = $this->updatePlace(
                    organisation: $organisation,
                    externalPlaceId: $externalPlaceId,
                    name: $standort_name,
                    lat: $standort_lat,
                    lng: $standort_lng,
                    address: $standort_adresse,
                    postcode: $standort_plz,
                    city: $standort_city
                );
                $event->place_id = $place->id;
            }

            $event->save();

        }

        $this->syncParentEventDates();
    }

    private function parseFestivalDate(Carbon|string|null $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && trim($value) === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->copy()->timezone(self::STORAGE_TIMEZONE);
        }

        return Carbon::parse($value, self::SOURCE_TIMEZONE)
            ->timezone(self::STORAGE_TIMEZONE);
    }

    private function syncParentEventDates(): void
    {
        $this->info('Syncing parent event dates...');
        $parentEventIds = Event::whereNotNull('parent_event_id')->distinct()->pluck('parent_event_id');

        foreach ($parentEventIds as $parentId) {
            $parent = Event::find($parentId);
            if (! $parent) {
                continue;
            }

            $earliestStart = $parent->subEvents()->min('start_date');
            $latestEnd = $parent->subEvents()->max('end_date');

            $parent->update([
                'start_date' => $earliestStart,
                'end_date' => $latestEnd,
            ]);
        }
    }

    private function createMoersFestivalEvents(bool $skipPreviousYears, int $currentFestivalYear): void
    {
        if ($skipPreviousYears) {
            (new CreateMoersFestivalCollectionEvent)->execute(year: $currentFestivalYear);

            return;
        }

        $finalYear = max(Carbon::now()->year, $currentFestivalYear);

        for ($i = 2023; $i <= $finalYear; $i++) {
            (new CreateMoersFestivalCollectionEvent)->execute(year: $i);
        }
    }

    private function currentFestivalYear(): int
    {
        $edition = FestivalEdition::current();

        if ($edition->year() !== null) {
            return $edition->year();
        }

        $fallbackYear = Carbon::now()->year;

        $this->warn("Could not parse the current festival year from '{$edition->collection}'. Falling back to {$fallbackYear}.");

        return $fallbackYear;
    }

    private function festivalYearFromParentEventIndex(int $parentEventIndex): int
    {
        return 2022 + $parentEventIndex;
    }

    private function filterEventsForImport(array $events, bool $skipPreviousYears, int $currentFestivalYear): array
    {
        if (! $skipPreviousYears) {
            return $events;
        }

        $skippedEvents = 0;

        $filteredEvents = collect($events)
            ->filter(function (array $event) use ($currentFestivalYear, &$skippedEvents) {
                $year = $this->festivalYearFromParentEventIndex((int) ($event['event'] ?? 0));

                if ($year < $currentFestivalYear) {
                    $skippedEvents++;

                    return false;
                }

                return true;
            })
            ->values()
            ->all();

        $this->info("Skipping {$skippedEvents} events from festival years before {$currentFestivalYear}.");

        return $filteredEvents;
    }

    /**
     * Creates or updates the place of the festival's own id. A new place belongs to the festival;
     * an existing one keeps its owner, as places are shared by all organisations.
     */
    public function updatePlace(
        Organisation $organisation,
        int $externalPlaceId,
        string $name,
        mixed $lat,
        mixed $lng,
        mixed $address,
        mixed $postcode,
        mixed $city
    ): Location {

        $location = Location::query()
            ->where('extras->external_id', '=', $externalPlaceId)
            ->first();

        $isNewLocation = ! $location;

        if (! $location) {
            $location = Location::make([
                'extras' => ['external_id' => $externalPlaceId],
                'published_at' => now(),
            ]);
            $location->organisation_id = $organisation->id;
        }

        $extras = is_array($location->extras) ? $location->extras : [];

        if (($extras['do_not_modify'] ?? false) === true) {
            $this->warn("Location '$location->name' is marked as do_not_modify. Skipping...");

            return $location;
        }

        $location->name = $name;
        $location->extras = [
            ...$extras,
            'external_id' => $externalPlaceId,
        ];
        $this->updateLocationStringAttribute($location, 'street_name', $address);
        $this->updateLocationStringAttribute($location, 'postalcode', $postcode);
        $this->updateLocationStringAttribute($location, 'postal_town', $city);
        $this->updateLocationCountryCode($location, 'DE');

        $coordinates = $this->normalizeCoordinatePair($lat, $lng);

        if ($coordinates !== null) {
            $location->lat = $coordinates['lat'];
            $location->lng = $coordinates['lng'];
        } elseif ($isNewLocation) {
            $location->lat = 0.0;
            $location->lng = 0.0;
        }

        $location->save();

        return $location;

    }

    private function updateLocationStringAttribute(Location $location, string $attribute, mixed $value): void
    {
        $normalizedValue = $this->normalizeFilledString($value);

        if ($normalizedValue === null) {
            return;
        }

        $location->{$attribute} = $normalizedValue;
    }

    private function updateLocationCountryCode(Location $location, mixed $value): void
    {
        if ($this->normalizeFilledString($location->country_code) !== null) {
            return;
        }

        $countryCode = $this->normalizeCountryCode($value);

        if ($countryCode === null) {
            return;
        }

        $location->country_code = $countryCode;
    }

    private function normalizeFilledString(mixed $value): ?string
    {
        if (
            ! is_string($value)
            && ! is_int($value)
            && ! is_float($value)
            && ! $value instanceof \Stringable
        ) {
            return null;
        }

        $normalizedValue = trim((string) $value);

        return $normalizedValue === '' ? null : $normalizedValue;
    }

    private function normalizeCountryCode(mixed $value): ?string
    {
        $countryCode = $this->normalizeFilledString($value);

        if ($countryCode === null) {
            return null;
        }

        $countryCode = strtoupper($countryCode);

        return preg_match('/^[A-Z]{2}$/', $countryCode) === 1 ? $countryCode : null;
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function normalizeCoordinatePair(mixed $lat, mixed $lng): ?array
    {
        $normalizedLat = $this->normalizeCoordinate($lat);
        $normalizedLng = $this->normalizeCoordinate($lng);

        if ($normalizedLat === null || $normalizedLng === null) {
            return null;
        }

        return [
            'lat' => $normalizedLat,
            'lng' => $normalizedLng,
        ];
    }

    private function normalizeCoordinate(mixed $value): ?float
    {
        $normalizedValue = $this->normalizeFilledString($value);

        if ($normalizedValue === null || ! is_numeric($normalizedValue)) {
            return null;
        }

        return (float) $normalizedValue;
    }

    public function loadMedia(Event $event, string $mediaUrl): void
    {
        try {
            $event
                ->addMediaFromUrl($mediaUrl)
                ->toMediaCollection('header');
        } catch (FileDoesNotExist $e) {
        } catch (FileIsTooBig $e) {
        } catch (FileCannotBeAdded $e) {
        }
    }

    public function updatePage(
        Event $event,
        string $text,
        string $text_en,
        string $subline,
        string $subline_en,
        string $collection
    ): void {

        $page = $event->page;

        if (! $page) {
            $this->warn("Page for event '$event->name' not existing yet. Creating...");
            $page = $event->page()->make([
                'published_at' => now(),
            ]);
            $page->organisation_id = $event->organisation_id;
        }

        $this->info("Updating page for event '$event->name'");

        $slug = $collection.Carbon::now()->format('y').'/e/'.str($event->name)->slug()->toString();

        $page->setTranslation('title', 'de', $event->name);
        $page->setTranslation('slug', 'de', $slug);

        if ($text != '') {
            $summaryDE = (new Editor)
                ->setContent($text)
                ->getText();
            $page->setTranslation('summary', 'de', $summaryDE);
        }
        if ($text_en != '') {
            $summaryEN = (new Editor)
                ->setContent($text_en)
                ->getText();
            $page->setTranslation('summary', 'en', $summaryEN);
        }

        $page->save();
        $event->page_id = $page->fresh()->id;

        // Find first page block with tip tap type or create it
        $textPageBlock = $page->blocks()
            ->where('type', '=', TipTapTextWithMedia::typeIdentifier())
            ->first();

        if (! $textPageBlock) {
            $textPageBlock = $page->blocks()->make([
                'type' => TipTapTextWithMedia::typeIdentifier(),
                'published_at' => now(),
                'order' => 1,
                'page_id' => $page->fresh()->id,
            ]);
        }

        $documentDE = $text != '' ? (new Editor)
            ->setContent($text)
            ->getDocument() : null;

        $documentEN = $text_en != '' ? (new Editor)
            ->setContent($text_en)
            ->getDocument() : null;

        $subline = str($subline)->trim()->toString();
        $subline_en = str($subline_en)->trim()->toString();

        $formattedSubline = $subline != '' ? $subline : null;
        $formattedSublineEN = $subline_en != '' ? $subline_en : null;

        $data = [
            'title' => $formattedSubline,
            'text' => $documentDE,
        ];

        $dataEN = [
            'title' => $formattedSublineEN ?? $formattedSubline,
            'text' => $documentEN ?? $documentDE,
        ];

        $textPageBlock->setTranslation('data', 'de', $data);
        $textPageBlock->setTranslation('data', 'en', $dataEN);
        $textPageBlock->save();

    }

    protected function deleteRemovedEvents(mixed $events, Organisation $organisation): void
    {
        $this->info('Found '.count($events).' events');

        // Find all events that are not in the external list anymore
        $externalIds = collect($events)->pluck('id')->toArray();

        $this->info('Found '.count($externalIds).' external ids');

        $eventsToDelete = Event::query()
            ->where('extras->collection', '=', FestivalEdition::current()->collection)
            ->where('organisation_id', '=', $organisation->id)
            ->whereNotIn('extras->external_id', $externalIds)
            ->where(function ($query) {
                $query
                    ->whereNull('extras->do_not_modify')
                    ->orWhere('extras->do_not_modify', false);
            })
            ->get();

        $this->info('Found '.count($eventsToDelete).' events to delete');

        foreach ($eventsToDelete as $eventToDelete) {
            $this->warn("Deleting event '$eventToDelete->name'");
            $eventToDelete->delete();
        }
    }
}

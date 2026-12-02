<?php

namespace App\Festival;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;

/**
 * One year of the moers festival. Its events carry the edition's collection name in
 * `extras.collection`; the festival's own pages and news use its short name in their slugs.
 */
final readonly class FestivalEdition
{
    private const COLLECTION_PATTERN = '/^moers-festival-(\d{4})$/';

    public function __construct(public string $collection) {}

    public static function current(): self
    {
        return new self((string) config('festival.current_collection'));
    }

    /**
     * The year of the edition, or null for a collection that is not named after one.
     */
    public function year(): ?int
    {
        return preg_match(self::COLLECTION_PATTERN, $this->collection, $matches) === 1 ? (int) $matches[1] : null;
    }

    /**
     * The name the website and older app versions use for the edition, e.g. `festival26`. A
     * collection that is not named after a year is its own short name, unchanged, as older app
     * versions received it.
     */
    public function shortName(): string
    {
        $year = $this->year();

        return $year === null ? $this->collection : 'festival'.substr((string) $year, -2);
    }

    /**
     * The imported events of the edition.
     *
     * @return Builder<Event>
     */
    public function events(): Builder
    {
        return $this->constrainEvents(Event::query());
    }

    /**
     * The places where events of the edition happen, as far as they are announced: an event
     * names its venue only once it is scheduled (Event::announcesVenue()), so a place whose
     * events are all unscheduled is not given away.
     *
     * @return Builder<Location>
     */
    public function venues(): Builder
    {
        return Location::query()->whereHas('events', fn (Builder $query) => $this->constrainEvents($query)->announcingVenue());
    }

    /**
     * Limits an event query or relation to the imported events of the edition, which belong to
     * the festival organisation (config cms.festival_organisation).
     *
     * @template TQuery of Builder|Relation
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function constrainEvents(Builder|Relation $query): Builder|Relation
    {
        return $query
            ->where('extras->collection', $this->collection)
            ->whereNotNull('extras->external_id')
            ->whereIn(
                $query->qualifyColumn('organisation_id'),
                Organisation::query()->select('id')->where('slug', config('cms.festival_organisation')),
            );
    }
}

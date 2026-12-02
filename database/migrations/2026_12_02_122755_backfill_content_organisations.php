<?php

use App\Festival\FestivalFeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives every content row without an owner its organisation (config/cms.php):
 *
 * - feeds: the festival feeds (FestivalFeed) belong to the festival, all others to the city;
 * - posts: the festival when one of their feeds is a festival feed or their page's slug, in any
 *   locale, has a festival news section (`<edition>/<section>/…`, festival.news.page_slug_sections);
 *   otherwise the city;
 * - events: an existing organisation (the organiser) is kept; events of a festival edition
 *   (`extras.collection` starting with `moers-festival`) belong to the festival, all others to
 *   the city;
 * - locations: the festival when the festival importer created them (`extras.external_id`) or
 *   only festival events take place there; otherwise the city;
 * - pages: the owner of the event or post that shows them, the festival first when one of them
 *   is the festival's, events before posts; unused pages belong to the city;
 * - tickets and livestream schedules: the festival when one of their events is the festival's,
 *   otherwise the owner of their first event; without events, tickets belong to the city and
 *   livestream schedules to the festival;
 * - radio broadcasts, parking areas, waste streets and trackers: the city.
 *
 * Rows are read without global scopes (soft deleted, unpublished and archived rows included) and
 * updated in chunks; rows that have an owner are left alone, so the migration can run again.
 * Rolling back gives back the events their missing organiser (those owned by the city); the
 * other owner columns are dropped by rolling back the migration that added them.
 */
return new class extends Migration
{
    private const int CHUNK_SIZE = 500;

    private int $festivalId;

    private int $cityId;

    public function up(): void
    {
        $this->festivalId = $this->organisationId(config('cms.festival_organisation'));
        $this->cityId = $this->organisationId(config('cms.city_organisation'));

        $this->assign('feeds', $this->festivalId, fn (Builder $query) => $query->whereIn('identifier', FestivalFeed::identifiers()));
        $this->assign('feeds', $this->cityId);

        $festivalNewsSlugPattern = $this->festivalNewsSlugPattern();

        $this->assign('posts', $this->festivalId, fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereExists(fn (Builder $feeds) => $feeds
                ->select(DB::raw(1))
                ->from('publications')
                ->join('feeds', 'feeds.id', '=', 'publications.feed_id')
                ->whereColumn('publications.post_id', 'posts.id')
                ->whereIn('feeds.identifier', FestivalFeed::identifiers()))
            ->when($festivalNewsSlugPattern !== null, fn (Builder $query) => $query->orWhereExists(fn (Builder $pages) => $pages
                ->select(DB::raw(1))
                ->from('mm_pages')
                ->whereColumn('mm_pages.id', 'posts.page_id')
                ->whereRaw($this->festivalNewsSlugCondition(), [$festivalNewsSlugPattern])))));
        $this->assign('posts', $this->cityId);

        $this->assign('events', $this->festivalId, fn (Builder $query) => $query->where('extras->collection', 'like', 'moers-festival%'));
        $this->assign('events', $this->cityId);

        $this->assign('locations', $this->festivalId, fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereNotNull('extras->external_id')
            ->orWhere(fn (Builder $query) => $query
                ->whereExists(fn (Builder $events) => $events->select(DB::raw(1))->from('events')->whereColumn('events.place_id', 'locations.id'))
                ->whereNotExists(fn (Builder $events) => $events
                    ->select(DB::raw(1))
                    ->from('events')
                    ->whereColumn('events.place_id', 'locations.id')
                    ->where('events.organisation_id', '<>', $this->festivalId)))));
        $this->assign('locations', $this->cityId);

        $this->assignFromUsers('mm_pages', $this->cityId, [
            ['table' => 'events', 'column' => 'page_id'],
            ['table' => 'posts', 'column' => 'page_id'],
        ]);

        $this->assignFromUsers('tickets', $this->cityId, [
            ['table' => 'events', 'through' => 'ticket_assignments', 'column' => 'ticket_id'],
        ]);

        $this->assignFromUsers('livestream_schedules', $this->festivalId, [
            ['table' => 'events', 'through' => 'livestream_items', 'column' => 'livestream_schedule_id'],
        ]);

        foreach (['radio_broadcasts', 'parking_areas', 'rubbish_streets', 'trackers'] as $table) {
            $this->assign($table, $this->cityId);
        }
    }

    public function down(): void
    {
        $city = DB::table('organisations')->where('slug', config('cms.city_organisation'))->value('id');

        if ($city === null) {
            return;
        }

        DB::table('events')
            ->select('id')
            ->where('organisation_id', $city)
            ->chunkById(self::CHUNK_SIZE, fn (Collection $rows) => DB::table('events')
                ->whereIn('id', $rows->pluck('id'))
                ->update(['organisation_id' => null]));
    }

    private function organisationId(string $slug): int
    {
        $id = DB::table('organisations')->where('slug', $slug)->whereNull('deleted_at')->value('id');

        if ($id === null) {
            throw new RuntimeException("The organisation '{$slug}' does not exist; the migration that creates it must run first.");
        }

        return (int) $id;
    }

    /**
     * Gives the rows of the table that have no owner yet, and match the condition, the organisation.
     *
     * @param  (Closure(Builder): mixed)|null  $condition
     */
    private function assign(string $table, int $organisationId, ?Closure $condition = null): void
    {
        DB::table($table)
            ->select("{$table}.id")
            ->whereNull("{$table}.organisation_id")
            ->when($condition !== null, fn (Builder $query) => $condition($query))
            ->chunkById(self::CHUNK_SIZE, fn (Collection $rows) => DB::table($table)
                ->whereIn('id', $rows->pluck('id'))
                ->update(['organisation_id' => $organisationId]), "{$table}.id", 'id');
    }

    /**
     * Gives the rows of the table that have no owner yet the owner of the rows that use them:
     * the festival when one of them is the festival's, otherwise the owner of the first user in
     * the order given (by id), otherwise the fallback.
     *
     * @param  list<array{table: string, column: string, through?: string}>  $users
     */
    private function assignFromUsers(string $table, int $fallbackId, array $users): void
    {
        $owners = collect($users)->map(fn (array $user): string => $this->ownerOfUsers($table, $user));
        $festivalWhenAnyIs = $owners->map(fn (string $owner): string => "{$owner} = {$this->festivalId}")->implode(' OR ');
        $candidates = $owners
            ->prepend("(SELECT {$this->festivalId} WHERE {$festivalWhenAnyIs})")
            ->push((string) $fallbackId)
            ->implode(', ');

        DB::table($table)
            ->select('id')
            ->whereNull('organisation_id')
            ->chunkById(self::CHUNK_SIZE, fn (Collection $rows) => DB::table($table)
                ->whereIn('id', $rows->pluck('id'))
                ->update(['organisation_id' => DB::raw("COALESCE({$candidates})")]));
    }

    /**
     * A subquery for the owner of the first row that uses a row of the table, festival first.
     *
     * @param  array{table: string, column: string, through?: string}  $user
     */
    private function ownerOfUsers(string $table, array $user): string
    {
        $from = isset($user['through'])
            ? "{$user['through']} JOIN {$user['table']} ON {$user['table']}.id = {$user['through']}.event_id"
            : $user['table'];
        $link = isset($user['through']) ? "{$user['through']}.{$user['column']}" : "{$user['table']}.{$user['column']}";

        return <<<SQL
            (SELECT {$user['table']}.organisation_id FROM {$from}
             WHERE {$link} = {$table}.id AND {$user['table']}.organisation_id IS NOT NULL
             ORDER BY ({$user['table']}.organisation_id = {$this->festivalId}) DESC, {$user['table']}.id
             LIMIT 1)
            SQL;
    }

    /**
     * Whether a page slug, in any locale, lies in a festival news section.
     */
    private function festivalNewsSlugCondition(): string
    {
        return <<<'SQL'
            CASE WHEN json_typeof(mm_pages.slug) = 'object'
                THEN EXISTS (SELECT 1 FROM json_each_text(mm_pages.slug) AS localized WHERE localized.value ~ ?)
                ELSE false
            END
            SQL;
    }

    /**
     * Festival pages are named `<edition>/<section>/<slug>`, with or without a leading slash.
     * Null when no news sections are configured.
     */
    private function festivalNewsSlugPattern(): ?string
    {
        $sections = collect(config('festival.news.page_slug_sections', []))
            ->filter(fn (mixed $section): bool => is_string($section) && trim($section, '/') !== '')
            ->map(fn (string $section): string => preg_quote(trim($section, '/')))
            ->implode('|');

        return $sections === '' ? null : "^/?[^/]+/({$sections})/";
    }
};

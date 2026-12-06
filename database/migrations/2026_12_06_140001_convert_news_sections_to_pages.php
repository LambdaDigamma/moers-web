<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const int TITLE_LIMIT = 200;

    /**
     * Turns every organisation's news tab sections into one published page, "News", whose
     * `blocks` are the sections as feed section rows in tab order, and assigns it to the News
     * screen (`app_screens.news`). A section's key becomes the row id the apps know it by,
     * `is_active` becomes `enabled`. The English localization overrides `blocks` only when an
     * English title differs. Sections without a feed of their organisation were never shown and
     * are left out. Organisations whose News screen already has a page are skipped, so running
     * it again changes nothing. The sections stay until the cleanup removes them.
     */
    public function up(): void
    {
        $organisationIds = DB::table('news_sections')->distinct()->orderBy('organisation_id')->pluck('organisation_id');

        foreach ($organisationIds as $organisationId) {
            DB::transaction(fn () => $this->convert((int) $organisationId));
        }
    }

    /**
     * The pages may have been edited since, so they stay.
     */
    public function down(): void {}

    private function convert(int $organisationId): void
    {
        $screens = DB::table('global_set_variables')
            ->where('organisation_id', $organisationId)
            ->where('handle', 'app_screens')
            ->where('locale', 'de')
            ->lockForUpdate()
            ->first();
        $screenData = $screens === null ? [] : (array) json_decode($screens->data, true);

        if (is_string($screenData['news'] ?? null) && $screenData['news'] !== '') {
            return;
        }

        $german = [];
        $english = [];

        foreach (DB::table('news_sections')->where('organisation_id', $organisationId)->orderBy('position')->orderBy('id')->get() as $section) {
            $feedIds = DB::table('news_section_feed')
                ->join('feeds', 'feeds.id', '=', 'news_section_feed.feed_id')
                ->where('news_section_feed.news_section_id', $section->id)
                ->where('feeds.organisation_id', $organisationId)
                ->whereNull('feeds.deleted_at')
                ->orderBy('news_section_feed.position')
                ->limit(10)
                ->pluck('feeds.id')
                ->map(fn (mixed $id): string => (string) $id)
                ->all();

            if ($feedIds === []) {
                continue;
            }

            $titles = array_filter((array) json_decode($section->title ?? 'null', true), fn (mixed $title): bool => is_string($title) && $title !== '');
            $hasLink = $section->link_title !== null && $section->link_title !== '' && $section->link_url !== null && $section->link_url !== '';

            $row = fn (?string $title): array => array_filter([
                'id' => $section->key,
                'type' => 'feed_section',
                'enabled' => (bool) $section->is_active,
                'title' => $title === null ? null : mb_substr($title, 0, self::TITLE_LIMIT),
                'show_title' => (bool) $section->show_title,
                'layout' => $section->layout,
                'feeds' => $feedIds,
                'limit' => max(1, min(50, (int) $section->item_limit)),
                'manual_order' => (bool) $section->manual_order && count($feedIds) === 1,
                'link_title' => $hasLink ? mb_substr($section->link_title, 0, 100) : null,
                'link_url' => $hasLink ? $section->link_url : null,
            ], fn (mixed $value): bool => $value !== null);

            $german[] = $row($titles['de'] ?? (reset($titles) ?: null));
            $english[] = $row($titles['en'] ?? (reset($titles) ?: null));
        }

        $pageId = (string) Str::uuid();
        $slug = $this->freeSlug($organisationId);
        $data = ['title' => 'News', 'blocks' => $german];
        $englishData = $english === $german ? [] : ['blocks' => $english];

        $this->insertEntry($pageId, $organisationId, 'de', null, $slug, $data);
        $this->insertEntry($englishId = (string) Str::uuid(), $organisationId, 'en', $pageId, $slug, $englishData);
        $this->recordPublish($pageId, 'de', $slug, $data);
        $this->recordPublish($englishId, 'en', $slug, $englishData);

        $screenData['news'] = $pageId;

        if ($screens === null) {
            DB::table('global_set_variables')->insert([
                'organisation_id' => $organisationId,
                'handle' => 'app_screens',
                'locale' => 'de',
                'data' => json_encode($screenData, JSON_THROW_ON_ERROR),
                'version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('global_set_variables')->where('id', $screens->id)->update([
                'data' => json_encode($screenData, JSON_THROW_ON_ERROR),
                'version' => $screens->version + 1,
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function insertEntry(string $id, int $organisationId, string $site, ?string $originId, string $slug, array $data): void
    {
        DB::table('entries')->insert([
            'id' => $id,
            'organisation_id' => $organisationId,
            'site' => $site,
            'origin_id' => $originId,
            'published' => true,
            'slug' => $slug,
            'collection' => 'pages',
            'blueprint' => 'page',
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordPublish(string $entryId, string $site, string $slug, array $data): void
    {
        DB::table('revisions')->insert([
            'key' => "collections/pages/{$site}/{$entryId}",
            'action' => 'publish',
            'message' => 'Aus den Bereichen des News-Tabs übernommen.',
            'attributes' => json_encode(['id' => $entryId, 'slug' => $slug, 'published' => true, 'data' => $data], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * `news`, or `news-2`, `news-3`, … when an organisation already has a page called so.
     */
    private function freeSlug(int $organisationId): string
    {
        $taken = DB::table('entries')
            ->where('organisation_id', $organisationId)
            ->where('collection', 'pages')
            ->where('slug', 'like', 'news%')
            ->pluck('slug')
            ->all();

        for ($suffix = 1; ; $suffix++) {
            $slug = $suffix === 1 ? 'news' : "news-{$suffix}";

            if (! in_array($slug, $taken, true)) {
                return $slug;
            }
        }
    }
};

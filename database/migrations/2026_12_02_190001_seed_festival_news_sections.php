<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The festival news tab as config/festival.php shipped it, now rows of the festival
     * organisation. A missing feed is created, so every section keeps a feed to fill it.
     *
     * @var list<array{key: string, feed: string, feed_name: array<string, string>, layout: string, item_limit: int, manual_order?: bool, show_title?: bool, title?: array<string, string>, link_title?: string, link_url?: string}>
     */
    private array $sections = [
        [
            'key' => 'featured',
            'feed' => 'moers-festival-featured',
            'feed_name' => ['de' => 'Highlights', 'en' => 'Highlights'],
            'layout' => 'hero',
            'item_limit' => 6,
            'manual_order' => true,
            'show_title' => false,
        ],
        [
            'key' => 'recaps',
            'feed' => 'moers-festival-recaps',
            'feed_name' => ['de' => 'Tagesrückblicke', 'en' => 'Daily recaps'],
            'layout' => 'videos',
            'item_limit' => 12,
        ],
        [
            'key' => 'latest',
            'feed' => 'moers-festival-news',
            'feed_name' => ['de' => 'Neuigkeiten', 'en' => 'News'],
            'layout' => 'list',
            'item_limit' => 20,
            'title' => ['de' => 'Neuigkeiten', 'en' => 'News'],
        ],
        [
            'key' => 'instagram',
            'feed' => 'moers-festival-instagram',
            'feed_name' => ['en' => 'Instagram', 'de' => 'Instagram'],
            'layout' => 'grid',
            'item_limit' => 18,
            'link_title' => '@moersfestival',
            'link_url' => 'https://www.instagram.com/moersfestival/',
        ],
    ];

    public function up(): void
    {
        $festivalId = DB::table('organisations')
            ->where('slug', config('cms.festival_organisation'))
            ->whereNull('deleted_at')
            ->value('id');

        if ($festivalId === null) {
            throw new RuntimeException("The festival organisation '".config('cms.festival_organisation')."' is missing; it owns the festival news tab.");
        }

        foreach ($this->sections as $position => $section) {
            if (DB::table('news_sections')->where('organisation_id', $festivalId)->where('key', $section['key'])->exists()) {
                continue;
            }

            $now = now();
            $sectionId = DB::table('news_sections')->insertGetId([
                'organisation_id' => $festivalId,
                'key' => $section['key'],
                'title' => isset($section['title']) ? json_encode($section['title']) : null,
                'show_title' => $section['show_title'] ?? true,
                'layout' => $section['layout'],
                'item_limit' => $section['item_limit'],
                'manual_order' => $section['manual_order'] ?? false,
                'link_title' => $section['link_title'] ?? null,
                'link_url' => $section['link_url'] ?? null,
                'position' => $position,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('news_section_feed')->insert([
                'news_section_id' => $sectionId,
                'feed_id' => $this->feedId($section['feed'], $section['feed_name'], $festivalId),
                'position' => 0,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('news_sections')
            ->whereIn('organisation_id', DB::table('organisations')->where('slug', config('cms.festival_organisation'))->select('id'))
            ->whereIn('key', array_column($this->sections, 'key'))
            ->delete();
    }

    /**
     * @param  array<string, string>  $name
     */
    private function feedId(string $identifier, array $name, int $festivalId): int
    {
        $feedId = DB::table('feeds')->where('identifier', $identifier)->orderByRaw('deleted_at is not null')->value('id');

        if ($feedId !== null) {
            return (int) $feedId;
        }

        return (int) DB::table('feeds')->insertGetId([
            'identifier' => $identifier,
            'name' => json_encode($name),
            'organisation_id' => $festivalId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};

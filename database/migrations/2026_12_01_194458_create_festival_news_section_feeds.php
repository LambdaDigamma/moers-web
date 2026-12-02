<?php

use Illuminate\Database\Migrations\Migration;
use Modules\News\Models\Feed;

return new class extends Migration
{
    /**
     * The feeds behind the "featured" and "recaps" sections of the festival news tab
     * (config/festival.php). Their names are the section titles the apps show.
     *
     * @var array<string, array{de: string, en: string}>
     */
    private array $feeds = [
        'moers-festival-featured' => ['de' => 'Highlights', 'en' => 'Highlights'],
        'moers-festival-recaps' => ['de' => 'Tagesrückblicke', 'en' => 'Daily recaps'],
    ];

    public function up(): void
    {
        foreach ($this->feeds as $identifier => $name) {
            if (Feed::query()->withTrashed()->byIdentifier($identifier)->exists()) {
                continue;
            }

            $feed = new Feed;
            $feed->identifier = $identifier;
            $feed->setTranslations('name', $name);
            $feed->save();
        }
    }

    public function down(): void
    {
        Feed::query()
            ->withTrashed()
            ->whereIn('identifier', array_keys($this->feeds))
            ->whereDoesntHave('posts')
            ->forceDelete();
    }
};

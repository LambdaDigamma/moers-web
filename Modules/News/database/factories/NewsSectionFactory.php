<?php

namespace Modules\News\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\NewsSection;
use Modules\News\NewsTab\NewsSectionLayout;

/**
 * @extends Factory<NewsSection>
 */
class NewsSectionFactory extends Factory
{
    protected $model = NewsSection::class;

    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'key' => fake()->unique()->slug(2),
            'layout' => NewsSectionLayout::List,
            'item_limit' => 10,
            'position' => 0,
        ];
    }

    /**
     * Shows the posts of the feeds, in the given order.
     */
    public function showing(Feed ...$feeds): static
    {
        return $this->afterCreating(function (NewsSection $section) use ($feeds): void {
            foreach (array_values($feeds) as $position => $feed) {
                $section->feeds()->attach($feed, ['position' => $position]);
            }
        });
    }
}

<?php

namespace Modules\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Content\Models\Entry;
use Modules\Management\Models\Organisation;

/**
 * Writes entry rows directly, without validation. Use EntryRepository to create entries the way
 * the editor does.
 *
 * @extends Factory<Entry>
 */
class EntryFactory extends Factory
{
    protected $model = Entry::class;

    public function definition(): array
    {
        $title = fake()->words(3, true);

        return [
            'organisation_id' => Organisation::factory(),
            'site' => 'de',
            'collection' => 'pages',
            'blueprint' => 'page',
            'slug' => fake()->unique()->slug(3),
            'published' => false,
            'data' => ['title' => $title],
            'version' => 1,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['published' => true]);
    }

    /**
     * A localization of the origin in the site, overriding nothing.
     */
    public function localizationOf(Entry $origin, string $site = 'en'): static
    {
        return $this->state(fn (): array => [
            'organisation_id' => $origin->organisation_id,
            'origin_id' => $origin->id,
            'site' => $site,
            'collection' => $origin->collection,
            'blueprint' => $origin->blueprint,
            'slug' => $origin->slug,
            'published' => $origin->published,
            'data' => [],
        ]);
    }
}

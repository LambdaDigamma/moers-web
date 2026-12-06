<?php

namespace Modules\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Content\Enums\RevisionAction;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;

/**
 * Writes revision rows directly. Use EntryRevisions to record revisions the way the editor does.
 *
 * @extends Factory<Revision>
 */
class RevisionFactory extends Factory
{
    protected $model = Revision::class;

    public function definition(): array
    {
        return [
            'key' => 'collections/pages/de/'.fake()->uuid(),
            'action' => RevisionAction::Revision,
            'user' => null,
            'message' => null,
            'attributes' => ['id' => fake()->uuid(), 'slug' => null, 'published' => false, 'data' => []],
        ];
    }

    /**
     * A revision of the entry holding its current attributes, or the given data.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function of(Entry $entry, ?array $data = null): static
    {
        return $this->state(fn (): array => [
            'key' => "collections/{$entry->collection}/{$entry->site}/{$entry->id}",
            'attributes' => ['id' => $entry->id, 'slug' => $entry->slug, 'published' => $entry->published, 'data' => $data ?? $entry->data],
        ]);
    }

    public function workingCopy(): static
    {
        return $this->state(fn (): array => ['action' => RevisionAction::Working]);
    }
}

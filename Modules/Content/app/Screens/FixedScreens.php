<?php

namespace Modules\Content\Screens;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Globals\GlobalSets;
use Modules\Content\Globals\GlobalVariables;
use Modules\Content\Models\Entry;
use Modules\Management\Models\Organisation;

/**
 * The screens of the apps that show a page an organisation assigns, such as the News tab
 * (`config/screens.php`). The assignment is the value of a global set field, stored in the set's
 * first site; the screen shows the page's published version in the site asked for, falling back
 * to the origin.
 */
final readonly class FixedScreens
{
    public function __construct(
        private GlobalVariables $globals,
        private GlobalSets $sets,
        private BlueprintRegistry $blueprints,
        private EntryRepository $entries,
    ) {}

    /**
     * @return list<string>
     */
    public function handles(): array
    {
        return array_keys(config('screens', []));
    }

    public function exists(string $screen): bool
    {
        return is_string(config('screens.'.$screen));
    }

    /**
     * The screen's name for editors: the display of its global set field.
     */
    public function label(string $screen): string
    {
        ['set' => $set, 'field' => $field] = $this->location($screen);

        return $this->blueprints->get($this->sets->get($set)->blueprintKey())->field($field)['display'] ?? $screen;
    }

    /**
     * The id of the origin entry assigned to the screen, if any.
     */
    public function assignedId(Organisation $organisation, string $screen): ?string
    {
        ['set' => $set, 'field' => $field] = $this->location($screen);
        $value = $this->globals->values($organisation, $set)[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Every screen with the id of its page, or null.
     *
     * @return array<string, string|null>
     */
    public function assignments(Organisation $organisation): array
    {
        $assignments = [];

        foreach ($this->handles() as $screen) {
            $assignments[$screen] = $this->assignedId($organisation, $screen);
        }

        return $assignments;
    }

    /**
     * The screens that show the entry.
     *
     * @return list<string>
     */
    public function showing(Organisation $organisation, string $entryId): array
    {
        return array_keys(array_filter($this->assignments($organisation), fn (?string $id): bool => $id === $entryId));
    }

    /**
     * What the screen shows in the site: the published localization of the assigned page, or its
     * published origin. Null when nothing is assigned or nothing of it is published.
     */
    public function page(Organisation $organisation, string $screen, string $site): ?Entry
    {
        $id = $this->assignedId($organisation, $screen);
        $origin = $id === null ? null : $this->entries->findById($organisation, $id);

        if ($origin === null || $origin->isLocalization()) {
            return null;
        }

        $origin->setRelation('organisation', $organisation);
        $page = $this->entries->forSite($origin, $site, publishedOnly: true);
        $page?->setRelation('organisation', $organisation);

        return $page;
    }

    /**
     * Assigns a page to the screen, or clears it with null. The page is checked like any value
     * of the field: it must be an entry of the organisation in the field's collections.
     *
     * @throws ValidationException
     * @throws StaleEntry
     */
    public function assign(Organisation $organisation, string $screen, ?string $entryId): void
    {
        ['set' => $set, 'field' => $field] = $this->location($screen);
        $site = $this->sets->get($set)->originSite();
        $values = $this->globals->values($organisation, $set, $site);

        if ($entryId === null) {
            unset($values[$field]);
        } else {
            $values[$field] = $entryId;
        }

        try {
            $this->globals->save($organisation, $set, $site, $values, $this->globals->version($organisation, $set, $site));
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['page' => array_merge(...array_values($exception->errors()))]);
        }
    }

    /**
     * @return array{set: string, field: string}
     */
    private function location(string $screen): array
    {
        $location = config('screens.'.$screen);

        if (! is_string($location) || preg_match('/^([a-z][a-z0-9_]*)\.([a-z][a-z0-9_]*)$/D', $location, $matches) !== 1) {
            throw new InvalidArgumentException("There is no fixed screen '{$screen}'.");
        }

        return ['set' => $matches[1], 'field' => $matches[2]];
    }
}

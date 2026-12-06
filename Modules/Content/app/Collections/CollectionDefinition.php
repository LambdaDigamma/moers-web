<?php

namespace Modules\Content\Collections;

/**
 * A collection config from `content/collections/{handle}.yaml`.
 */
final readonly class CollectionDefinition
{
    /**
     * @param  list<string>  $sites  the first is where origin entries are created: the default site when the collection has it
     * @param  list<string>  $blueprints  the first is the default
     */
    public function __construct(
        public string $handle,
        public string $title,
        public array $sites,
        public bool $propagate,
        public bool $revisions,
        public array $blueprints,
    ) {}

    public function originSite(): string
    {
        return $this->sites[0];
    }

    public function hasSite(string $site): bool
    {
        return in_array($site, $this->sites, true);
    }

    public function hasBlueprint(string $blueprint): bool
    {
        return in_array($blueprint, $this->blueprints, true);
    }

    public function defaultBlueprint(): string
    {
        return $this->blueprints[0];
    }

    public function blueprintKey(?string $blueprint = null): string
    {
        return 'collections.'.$this->handle.'.'.($blueprint ?? $this->defaultBlueprint());
    }
}

<?php

namespace Modules\Content\Globals;

/**
 * A global set config from `content/globals/{handle}.yaml`. Its fields are in the blueprint
 * `resources/blueprints/globals/{handle}.yaml`.
 */
final readonly class GlobalSetDefinition
{
    /**
     * @param  list<string>  $sites  the first holds the values the other sites inherit
     */
    public function __construct(
        public string $handle,
        public string $title,
        public array $sites,
    ) {}

    public function originSite(): string
    {
        return $this->sites[0];
    }

    public function hasSite(string $site): bool
    {
        return in_array($site, $this->sites, true);
    }

    public function blueprintKey(): string
    {
        return 'globals.'.$this->handle;
    }
}

<?php

namespace Modules\Content\Sites;

/**
 * One language version of the content, as defined in `resources/sites.yaml`.
 */
final readonly class Site
{
    public function __construct(
        public string $handle,
        public string $name,
        public string $locale,
        public string $lang,
    ) {}
}

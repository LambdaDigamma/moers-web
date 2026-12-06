<?php

namespace Modules\Content\Fields;

use Modules\Content\Sites\Site;
use Modules\Management\Models\Organisation;

/**
 * Who owns the values, which site they are for and where in the values a field sits. Errors are
 * keyed by `path` (`blocks.2.title`). One context, and so one processing state, is made per pass.
 */
final readonly class FieldContext
{
    public const int MAX_DEPTH = 16;

    public function __construct(
        public Organisation $organisation,
        public Site $site,
        public ResourceCatalogs $catalogs,
        public string $path = '',
        public int $depth = 0,
        public FieldProcessingState $state = new FieldProcessingState,
    ) {}

    public function child(string|int $segment): self
    {
        return new self(
            organisation: $this->organisation,
            site: $this->site,
            catalogs: $this->catalogs,
            path: ltrim($this->path.'.'.$segment, '.'),
            depth: $this->depth + 1,
            state: $this->state,
        );
    }

    public function catalog(string $resource): ?ResourceCatalog
    {
        return $this->catalogs->get($resource);
    }
}

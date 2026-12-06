<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A group of replicator sets, for the editor's add-set menu.
 */
#[TypeScript]
final class SetGroupData extends Data
{
    public function __construct(
        public string $handle,
        public string $display,
        public ?string $instructions,
        public ?string $icon,
    ) {}

    /**
     * @param  array<string, mixed>  $group
     */
    public static function fromGroup(array $group): self
    {
        return new self(
            handle: $group['handle'],
            display: $group['display'],
            instructions: $group['instructions'] ?? null,
            icon: $group['icon'] ?? null,
        );
    }
}

<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Everything the entry editor needs for one entry in one site. `values` are the editor values
 * (the working copy, if there is one, with what the entry inherits); `originValues` are the
 * origin's values a localization falls back to; `version` goes back with every save; `abilities`
 * say which actions the user may take.
 */
#[TypeScript]
final class EntryEditorData extends Data
{
    /**
     * @param  list<EntrySiteData>  $sites
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>|null  $originValues
     * @param  list<string>  $overriddenFields
     * @param  array<string, FieldMetaData>  $meta
     */
    public function __construct(
        public string $id,
        public string $collection,
        public string $site,
        #[DataCollectionOf(EntrySiteData::class)]
        public array $sites,
        public ?string $originId,
        #[LiteralTypeScriptType('Record<string, unknown>')]
        public array $values,
        #[LiteralTypeScriptType('Record<string, unknown> | null')]
        public ?array $originValues,
        #[LiteralTypeScriptType('Array<string>')]
        public array $overriddenFields,
        public int $version,
        public bool $published,
        public bool $hasWorkingCopy,
        public BlueprintData $blueprint,
        #[LiteralTypeScriptType('Record<string, Modules.Content.Data.FieldMetaData>')]
        public array $meta,
        public EntryAbilitiesData $abilities = new EntryAbilitiesData,
    ) {}
}

<?php

namespace Modules\Content\Entries;

use Modules\Content\Blueprints\Blueprint;
use Modules\Content\Blueprints\FieldConditions;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;

/**
 * What a localization (of an entry or of a global set) stores: the localizable fields it
 * overrides. A field is overridden when its key is stored, whatever the value, so a
 * localization can also empty a field its origin fills: an empty value ('', [] or null) is
 * stored as null, which every fieldtype reads like a missing value. Leaving the key out
 * inherits the field again.
 *
 * Fields shared by all sites cannot be overridden: sent along unchanged they are ignored,
 * changed they are an error.
 */
final readonly class LocalizationOverrides
{
    public const string SHARED_FIELD = 'Dieses Feld gilt für alle Sprachen. Bearbeite es in der Ausgangssprache.';

    public function __construct(private FieldPipeline $pipeline) {}

    /**
     * Splits the values sent for a localization into the overrides and the errors for shared
     * fields that differ from what the localization inherits.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $inherited
     * @return array{overrides: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function separate(array $values, array $inherited, Blueprint $blueprint, FieldContext $context): array
    {
        $errors = [];

        foreach ($values as $handle => $value) {
            if (! $blueprint->has($handle) || $blueprint->isLocalizable($handle)) {
                continue;
            }

            if ($this->pipeline->normalise($blueprint->fields[$handle], $value, $context) != ($inherited[$handle] ?? null)) {
                $errors[$handle][] = self::SHARED_FIELD;
            }

            unset($values[$handle]);
        }

        return ['overrides' => $values, 'errors' => $errors];
    }

    /**
     * The data to store, in blueprint order: the processed overrides and, as null, the overrides
     * that were sent empty (which processing leaves out).
     *
     * @param  array<string, mixed>  $processed  what the pipeline made of the merged values
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $merged  the values the conditions were checked against
     * @return array<string, mixed>
     */
    public function stored(array $processed, array $overrides, Blueprint $blueprint, array $merged): array
    {
        $stored = [];

        foreach ($blueprint->fields as $handle => $field) {
            if (! array_key_exists($handle, $overrides)) {
                continue;
            }

            if (array_key_exists($handle, $processed)) {
                $stored[$handle] = $processed[$handle];
            } elseif ($this->pipeline->fieldtype($field)->isEmpty($overrides[$handle]) && FieldConditions::visible($field, $merged)) {
                $stored[$handle] = null;
            }
        }

        return $stored;
    }
}

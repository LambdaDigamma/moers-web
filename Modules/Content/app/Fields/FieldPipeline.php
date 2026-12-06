<?php

namespace Modules\Content\Fields;

use Illuminate\Validation\ValidationException;
use Modules\Content\Blueprints\FieldConditions;

/**
 * Runs a list of compiled fields through their fieldtypes. Editing, validation, delivery and
 * reference checks all go through here, so a value is understood the same way everywhere.
 *
 * @phpstan-import-type CompiledField from Fieldtype
 */
final readonly class FieldPipeline
{
    public function __construct(private FieldtypeRegistry $types) {}

    /**
     * @param  CompiledField  $field
     */
    public function fieldtype(array $field): Fieldtype
    {
        return $this->types->get($field['type']);
    }

    /**
     * Validates editor values and returns what to store. Undeclared keys are refused; fields
     * hidden by their conditions and empty fields are left out.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     * @return array<string, mixed>
     *
     * @throws ValidationException with errors keyed by path
     */
    public function process(array $values, array $fields, FieldContext $context): array
    {
        if ($context->depth > FieldContext::MAX_DEPTH) {
            throw ValidationException::withMessages([$context->path => ['Die Werte sind zu tief verschachtelt.']]);
        }

        $errors = [];

        foreach (array_diff_key($values, $fields) as $handle => $value) {
            $errors[$context->child($handle)->path][] = 'Dieses Feld gibt es hier nicht.';
        }

        $result = [];

        foreach ($fields as $handle => $field) {
            if (! FieldConditions::visible($field, $values)) {
                continue;
            }

            $fieldContext = $context->child($handle);
            $type = $this->fieldtype($field);
            $value = $values[$handle] ?? null;

            if ($type->isEmpty($value)) {
                if ($field['required']) {
                    $errors[$fieldContext->path][] = 'Dieses Feld ist ein Pflichtfeld.';
                }

                continue;
            }

            try {
                $processed = $type->process($value, $field, $fieldContext, $this);
                $type->validate($processed, $field, $fieldContext);
                $result[$handle] = $processed;
            } catch (ValidationException $exception) {
                $errors = array_merge_recursive($errors, $exception->errors());
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /**
     * One editor value as it would be stored: null when empty or malformed. Used to compare what
     * an editor sent with a stored value, such as a shared field in a localization. Runs as a pass
     * of its own, so row ids it sees do not count against the values processed next.
     *
     * @param  CompiledField  $field
     */
    public function normalise(array $field, mixed $value, FieldContext $context): mixed
    {
        $type = $this->fieldtype($field);

        if ($type->isEmpty($value)) {
            return null;
        }

        $context = new FieldContext($context->organisation, $context->site, $context->catalogs);

        try {
            return $type->process($value, $field, $context->child($field['handle']), $this);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * Stored values → editor values, with the defaults of missing fields.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     * @return array<string, mixed>
     */
    public function prepare(array $values, array $fields, FieldContext $context): array
    {
        $prepared = [];

        foreach ($fields as $handle => $field) {
            $type = $this->fieldtype($field);
            $value = array_key_exists($handle, $values) ? $values[$handle] : $type->default($field);
            $prepared[$handle] = $type->prepare($value, $field, $context->child($handle), $this);
        }

        return $prepared;
    }

    /**
     * What the editor needs to know about each field besides its value.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     * @return array<string, array{path: string, type: string, visible: bool, required: bool, meta: array<string, mixed>}>
     */
    public function metadata(array $values, array $fields, FieldContext $context): array
    {
        $metadata = [];

        foreach ($fields as $handle => $field) {
            $type = $this->fieldtype($field);
            $fieldContext = $context->child($handle);
            $value = array_key_exists($handle, $values) ? $values[$handle] : $type->default($field);

            $metadata[$handle] = [
                'path' => $fieldContext->path,
                'type' => $field['type'],
                'visible' => FieldConditions::visible($field, $values),
                'required' => $field['required'],
                'meta' => $type->metadata($value, $field, $fieldContext, $this),
            ];
        }

        return $metadata;
    }

    /**
     * Stored values → delivered values. Hidden and empty fields are left out.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     * @return array<string, mixed>
     */
    public function deliver(array $values, array $fields, FieldContext $context): array
    {
        if ($context->depth === 0) {
            $this->preload($values, $fields, $context);
        }

        $delivered = [];

        foreach ($fields as $handle => $field) {
            $type = $this->fieldtype($field);

            if (! FieldConditions::visible($field, $values) || $type->isEmpty($values[$handle] ?? null)) {
                continue;
            }

            $delivered[$handle] = $type->deliver($values[$handle], $field, $context->child($handle), $this);
        }

        return $delivered;
    }

    /**
     * Lets every fieldtype load what the values will look up in one go, so values with many
     * rows cost as many queries to deliver as values with few.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     */
    private function preload(array $values, array $fields, FieldContext $context): void
    {
        $lookups = $this->lookups($values, $fields, $context);

        if ($lookups === []) {
            return;
        }

        foreach ($this->types->types() as $type) {
            $this->types->get($type)->preload($lookups, $context);
        }
    }

    /**
     * What delivering the values will look up, as `type::id`.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     * @return list<string>
     */
    public function lookups(array $values, array $fields, FieldContext $context): array
    {
        $lookups = [];

        foreach ($fields as $handle => $field) {
            $type = $this->fieldtype($field);

            if ($type->isEmpty($values[$handle] ?? null)) {
                continue;
            }

            $lookups = [...$lookups, ...$type->lookups($values[$handle], $field, $context->child($handle), $this)];
        }

        return array_values(array_unique($lookups));
    }

    /**
     * The `type::id` references held by the stored values.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, CompiledField>  $fields
     * @return list<string>
     */
    public function references(array $values, array $fields, FieldContext $context): array
    {
        $references = [];

        foreach ($fields as $handle => $field) {
            $type = $this->fieldtype($field);

            if ($type->isEmpty($values[$handle] ?? null)) {
                continue;
            }

            $references = [...$references, ...$type->references($values[$handle], $field, $context->child($handle), $this)];
        }

        return array_values(array_unique($references));
    }

    /**
     * The defaults of the fields that declare one.
     *
     * @param  array<string, CompiledField>  $fields
     * @return array<string, mixed>
     */
    public function defaults(array $fields): array
    {
        $defaults = [];

        foreach ($fields as $handle => $field) {
            $default = $this->fieldtype($field)->default($field);

            if ($default !== null) {
                $defaults[$handle] = $default;
            }
        }

        return $defaults;
    }
}

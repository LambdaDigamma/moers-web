<?php

namespace Modules\Content\Fields\Types;

use Illuminate\Validation\ValidationException;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\SetValidators;

/**
 * An ordered list of rows, each one of the field's sets: `{id, type, enabled, …set fields}`.
 * The editor gives every new row an id; the id is the row's identity for the apps, so it must
 * match `^[a-zA-Z0-9_-]{1,100}$` and be unique within the entry. Disabled rows are kept but not
 * delivered. The blueprint compiler compiles `sets` (grouped, or flat in the group `main`). A row
 * whose fields are valid is also checked by the validators registered for its set (SetValidators).
 *
 * @phpstan-import-type CompiledField from Fieldtype
 */
class ReplicatorFieldtype extends Fieldtype
{
    public const string ROW_ID = '/^[a-zA-Z0-9_-]{1,100}$/D';

    public const array ROW_KEYS = ['id', 'type', 'enabled'];

    private const int MAX_ROWS_PER_ENTRY = 2000;

    public function __construct(private readonly SetValidators $setValidators = new SetValidators) {}

    public function configKeys(): array
    {
        return ['sets', 'min_sets', 'max_sets'];
    }

    public function compileConfig(array $config, string $context): array
    {
        foreach (['min_sets', 'max_sets'] as $key) {
            if (array_key_exists($key, $config) && (! is_int($config[$key]) || $config[$key] < 0 || $config[$key] > self::MAX_ROWS_PER_ENTRY)) {
                throw InvalidContentDefinition::at($context.'.'.$key, 'Expected a whole number up to '.self::MAX_ROWS_PER_ENTRY.'.');
            }
        }

        if (isset($config['min_sets'], $config['max_sets']) && $config['min_sets'] > $config['max_sets']) {
            throw InvalidContentDefinition::at($context, 'min_sets must not be greater than max_sets.');
        }

        return $config;
    }

    public function acceptsDefault(mixed $value, array $field): bool
    {
        return $value === [];
    }

    public function prepare(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_array($value)) {
            return [];
        }

        $rows = [];

        foreach (array_values($value) as $index => $row) {
            $set = is_array($row) ? $this->set($field, $row['type'] ?? null) : null;

            if ($set === null) {
                continue;
            }

            $rows[] = [
                'id' => $row['id'],
                'type' => $row['type'],
                'enabled' => $row['enabled'] ?? true,
                ...$pipeline->prepare($this->rowValues($row), $set['fields'], $context->child($index)),
            ];
        }

        return $rows;
    }

    public function metadata(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        $rows = [];

        foreach (is_array($value) ? array_values($value) : [] as $index => $row) {
            $set = is_array($row) ? $this->set($field, $row['type'] ?? null) : null;

            if ($set !== null && is_string($row['id'] ?? null)) {
                $rows[$row['id']] = $pipeline->metadata($this->rowValues($row), $set['fields'], $context->child($index));
            }
        }

        return ['rows' => $rows];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->invalid($context, 'Die Blöcke haben ein ungültiges Format.');
        }

        $max = $field['config']['max_sets'] ?? self::MAX_ROWS_PER_ENTRY;
        $min = $field['config']['min_sets'] ?? 0;

        if (count($value) > $max || count($value) < $min) {
            $this->invalid($context, "Füge {$min} bis {$max} Blöcke hinzu.");
        }

        $errors = [];
        $rows = [];

        foreach ($value as $index => $row) {
            $rowContext = $context->child($index);

            if (! is_array($row) || ($row !== [] && array_is_list($row))) {
                $errors[$rowContext->path][] = 'Dieser Block hat ein ungültiges Format.';

                continue;
            }

            $id = $row['id'] ?? null;

            if (! is_string($id) || preg_match(self::ROW_ID, $id) !== 1) {
                $errors[$rowContext->path.'.id'][] = 'Jeder Block braucht eine ID aus bis zu 100 Buchstaben, Ziffern, Binde- oder Unterstrichen.';

                continue;
            }

            if (isset($context->state->rowIds[$id])) {
                $errors[$rowContext->path.'.id'][] = 'Ein anderer Block hat schon diese ID.';

                continue;
            }

            $context->state->rowIds[$id] = true;

            if (++$context->state->rowCount > self::MAX_ROWS_PER_ENTRY) {
                $this->invalid($context, 'Der Eintrag hat zu viele Blöcke.');
            }

            $set = $this->set($field, $row['type'] ?? null);

            if ($set === null) {
                $errors[$rowContext->path.'.type'][] = 'Wähle einen Blocktyp dieses Felds.';

                continue;
            }

            if (! is_bool($row['enabled'] ?? true)) {
                $errors[$rowContext->path.'.enabled'][] = 'Wähle an oder aus.';

                continue;
            }

            try {
                $values = $pipeline->process($this->rowValues($row), $set['fields'], $rowContext);
            } catch (ValidationException $exception) {
                $errors = array_merge_recursive($errors, $exception->errors());

                continue;
            }

            $setErrors = $this->setValidators->errors($row['type'], $values);

            foreach ($setErrors as $handle => $messages) {
                $errors[$rowContext->child($handle)->path] = [...$errors[$rowContext->child($handle)->path] ?? [], ...$messages];
            }

            if ($setErrors === []) {
                $rows[] = ['id' => $id, 'type' => $row['type'], 'enabled' => $row['enabled'] ?? true, ...$values];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    public function deliver(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        $rows = [];

        foreach (array_values($value) as $index => $row) {
            $set = $this->set($field, $row['type'] ?? null);

            if ($set === null || ($row['enabled'] ?? true) === false) {
                continue;
            }

            $rows[] = [
                'id' => $row['id'],
                'type' => $row['type'],
                ...$pipeline->deliver($this->rowValues($row), $set['fields'], $context->child($index)),
            ];
        }

        return $rows;
    }

    public function lookups(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        $lookups = [];

        foreach (array_values($value) as $index => $row) {
            $set = $this->set($field, $row['type'] ?? null);

            if ($set !== null && ($row['enabled'] ?? true) !== false) {
                $lookups = [...$lookups, ...$pipeline->lookups($this->rowValues($row), $set['fields'], $context->child($index))];
            }
        }

        return $lookups;
    }

    public function references(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        $references = [];

        foreach (array_values($value) as $index => $row) {
            $set = $this->set($field, $row['type'] ?? null);

            if ($set !== null) {
                $references = [...$references, ...$pipeline->references($this->rowValues($row), $set['fields'], $context->child($index))];
            }
        }

        return $references;
    }

    /**
     * @param  CompiledField  $field
     * @return array<string, mixed>|null
     */
    private function set(array $field, mixed $type): ?array
    {
        return is_string($type) ? ($field['config']['sets'][$type] ?? null) : null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function rowValues(array $row): array
    {
        return array_diff_key($row, array_flip(self::ROW_KEYS));
    }
}

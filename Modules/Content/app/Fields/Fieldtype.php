<?php

namespace Modules\Content\Fields;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * One kind of field. Every value passes through the same steps, whichever way it travels:
 *
 * - `default`: the value of a new field;
 * - `prepare`: stored value → editor value;
 * - `metadata`: what the editor needs besides the value (labels of picked items, sets, …);
 * - `process`: editor value → stored value, refusing anything malformed;
 * - `validate`: the blueprint's `validate` rules on the processed value;
 * - `deliver`: stored value → value handed to delivery (API, website);
 * - `references`: the `type::id` references the value holds, to refuse deleting what is in use.
 *
 * The compiled field (`$field`) has the common keys and the type's own keys under `config`.
 *
 * @phpstan-type CompiledField array{handle: string, type: string, display: string, instructions?: string, localizable: bool, required: bool, validate: list<string>, width?: int, if?: array<string, scalar>, unless?: array<string, scalar>, default?: mixed, config: array<string, mixed>}
 */
abstract class Fieldtype
{
    /**
     * German messages for the validation rules blueprints may use (BlueprintCompiler::RULES).
     *
     * @var array<string, string|array<string, string>>
     */
    private const array RULE_MESSAGES = [
        'string' => 'Gib einen Text ein.',
        'integer' => 'Gib eine ganze Zahl ein.',
        'numeric' => 'Gib eine Zahl ein.',
        'boolean' => 'Wähle an oder aus.',
        'email' => 'Gib eine gültige E-Mail-Adresse ein.',
        'alpha_dash' => 'Verwende nur Buchstaben, Ziffern, Binde- und Unterstriche.',
        'lowercase' => 'Verwende nur Kleinbuchstaben.',
        'in' => 'Wähle einen der erlaubten Werte.',
        'min' => [
            'string' => 'Verwende mindestens :min Zeichen.',
            'numeric' => 'Gib eine Zahl ab :min ein.',
            'array' => 'Wähle mindestens :min Einträge.',
            'file' => 'Die Datei muss mindestens :min KB groß sein.',
        ],
        'max' => [
            'string' => 'Verwende höchstens :max Zeichen.',
            'numeric' => 'Gib eine Zahl bis :max ein.',
            'array' => 'Wähle höchstens :max Einträge.',
            'file' => 'Die Datei darf höchstens :max KB groß sein.',
        ],
        'between' => [
            'string' => 'Verwende :min bis :max Zeichen.',
            'numeric' => 'Gib eine Zahl von :min bis :max ein.',
            'array' => 'Wähle :min bis :max Einträge.',
            'file' => 'Die Datei muss :min bis :max KB groß sein.',
        ],
    ];

    /**
     * The configuration keys this type accepts in a blueprint, besides the common ones.
     *
     * @return list<string>
     */
    public function configKeys(): array
    {
        return [];
    }

    /**
     * Checks and normalises the type's own configuration keys.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function compileConfig(array $config, string $context): array
    {
        return $config;
    }

    /**
     * Whether a `default` from a blueprint is a valid value of this type.
     *
     * @param  CompiledField  $field
     */
    public function acceptsDefault(mixed $value, array $field): bool
    {
        return false;
    }

    /**
     * The validation rules every value of this type passes, before the blueprint's own.
     *
     * @return list<string>
     */
    protected function baseRules(): array
    {
        return [];
    }

    /**
     * @param  CompiledField  $field
     */
    public function default(array $field): mixed
    {
        return $field['default'] ?? null;
    }

    public function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * @param  CompiledField  $field
     */
    public function prepare(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        return $value;
    }

    /**
     * @param  CompiledField  $field
     * @return array<string, mixed>
     */
    public function metadata(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return [];
    }

    /**
     * Turns a non-empty editor value into the stored value.
     *
     * @param  CompiledField  $field
     *
     * @throws ValidationException when the value is malformed
     */
    abstract public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed;

    /**
     * Applies the blueprint's `validate` rules to a processed, non-empty value.
     *
     * @param  CompiledField  $field
     *
     * @throws ValidationException
     */
    public function validate(mixed $value, array $field, FieldContext $context): void
    {
        $rules = array_values(array_filter($field['validate'], fn (string $rule): bool => $rule !== 'url'));

        if (in_array('url', $field['validate'], true) && ! SafeUrl::check($value)) {
            $this->invalid($context, 'Gib eine vollständige http(s)-, mailto:- oder tel:-Adresse ein.');
        }

        $rules = [...$this->baseRules(), ...$rules];

        if ($rules === []) {
            return;
        }

        $validator = Validator::make(['value' => $value], ['value' => $rules], self::RULE_MESSAGES, ['value' => $field['display']]);

        if ($validator->fails()) {
            throw ValidationException::withMessages([$context->path => $validator->errors()->get('value')]);
        }
    }

    /**
     * @param  CompiledField  $field
     */
    public function deliver(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        return $value;
    }

    /**
     * What delivering the value will look up, as `type::id`, found without a query. Before a
     * delivery the pipeline gathers them for all values and hands them to preload().
     *
     * @param  CompiledField  $field
     * @return list<string>
     */
    public function lookups(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return [];
    }

    /**
     * Loads, before a delivery, what the values will look up (the lookups of all values of the
     * pass), so that delivering each value needs no query of its own. The loaded things go to
     * the pass's state.
     *
     * @param  list<string>  $lookups
     */
    public function preload(array $lookups, FieldContext $context): void {}

    /**
     * @param  CompiledField  $field
     * @return list<string>
     */
    public function references(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return [];
    }

    protected function invalid(FieldContext $context, string $message): never
    {
        throw ValidationException::withMessages([$context->path => [$message]]);
    }
}

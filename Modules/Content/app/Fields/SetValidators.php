<?php

namespace Modules\Content\Fields;

use Closure;

/**
 * Checks across the fields of one replicator set that single fields cannot make, such as two
 * fields that only make sense together. Other modules register them by set handle; the
 * replicator runs them on a row once its fields are valid, with the values as they will be
 * stored, and reports the errors under the row's fields.
 */
final class SetValidators
{
    /**
     * @var array<string, list<Closure(array<string, mixed>): array<string, list<string>>>>
     */
    private array $validators = [];

    /**
     * @param  Closure(array<string, mixed>): array<string, list<string>>  $validator  returns messages by field handle
     */
    public function register(string $set, Closure $validator): void
    {
        $this->validators[$set][] = $validator;
    }

    /**
     * The messages of every validator of the set, by field handle.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, list<string>>
     */
    public function errors(string $set, array $values): array
    {
        $errors = [];

        foreach ($this->validators[$set] ?? [] as $validator) {
            $errors = array_merge_recursive($errors, $validator($values));
        }

        return $errors;
    }
}

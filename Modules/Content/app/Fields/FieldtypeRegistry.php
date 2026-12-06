<?php

namespace Modules\Content\Fields;

use InvalidArgumentException;

/**
 * Maps the `type` of a blueprint field to its fieldtype. Only registered types compile.
 */
final class FieldtypeRegistry
{
    /**
     * @var array<string, Fieldtype>
     */
    private array $types = [];

    /**
     * @param  array<string, Fieldtype>  $types
     */
    public function __construct(array $types = [])
    {
        foreach ($types as $type => $fieldtype) {
            $this->register($type, $fieldtype);
        }
    }

    public function register(string $type, Fieldtype $fieldtype): void
    {
        $this->types[$type] = $fieldtype;
    }

    public function has(mixed $type): bool
    {
        return is_string($type) && array_key_exists($type, $this->types);
    }

    public function get(string $type): Fieldtype
    {
        return $this->types[$type] ?? throw new InvalidArgumentException("The fieldtype '{$type}' is not registered.");
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->types);
    }
}

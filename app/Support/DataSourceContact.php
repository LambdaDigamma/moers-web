<?php

namespace App\Support;

use JsonSerializable;

/**
 * Who runs a data source and can fix it.
 */
final readonly class DataSourceContact implements JsonSerializable
{
    /**
     * @param  string|null  $phone  in international format with separators, such as `+49 2841 201-942`
     */
    public function __construct(
        public string $name,
        public ?string $email = null,
        public ?string $phone = null,
    ) {}

    /**
     * @return array{name: string, email: string|null, phone: string|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
        ];
    }
}

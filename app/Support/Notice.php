<?php

namespace App\Support;

use App\Enums\NoticeSeverity;
use JsonSerializable;

/**
 * A message for the people using a client, written by the server in the language of the request,
 * so its wording can change without a client release.
 */
final readonly class Notice implements JsonSerializable
{
    public function __construct(
        public NoticeSeverity $severity,
        public string $title,
        public string $message,
    ) {}

    /**
     * @return array{severity: string, title: string, message: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'severity' => $this->severity->value,
            'title' => $this->title,
            'message' => $this->message,
        ];
    }
}

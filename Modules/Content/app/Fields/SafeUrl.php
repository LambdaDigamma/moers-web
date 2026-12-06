<?php

namespace Modules\Content\Fields;

/**
 * Whether a URL is safe to hand to the apps and the website: absolute `http`/`https` with a host,
 * or `mailto:`/`tel:` with a target. Relative URLs, other schemes, whitespace, control characters
 * and HTML entities that decode into something else are refused.
 */
final class SafeUrl
{
    public static function check(mixed $value): bool
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2048) {
            return false;
        }

        if (preg_match('/[\x00-\x20\x7f\\\\]/', $value) === 1) {
            return false;
        }

        if (html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $value) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['scheme'])) {
            return false;
        }

        return match (strtolower($parts['scheme'])) {
            'http', 'https' => ($parts['host'] ?? '') !== '' && str_starts_with(strtolower($value), strtolower($parts['scheme']).'://'),
            'mailto', 'tel' => ($parts['path'] ?? '') !== '',
            default => false,
        };
    }
}

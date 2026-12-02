<?php

namespace App\Support;

/**
 * The scheme of a URL by the RFC 3986 grammar. parse_url() is not enough: it finds no scheme
 * in deep links with an empty host (moersfestival:///events/123) or in short tel: numbers
 * (tel:112, read as host and port).
 */
final class UrlScheme
{
    /**
     * The lowercased scheme, or null when the URL has none.
     */
    public static function of(string $url): ?string
    {
        return preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $matches) === 1 ? strtolower($matches[1]) : null;
    }

    /**
     * @param  list<string>  $schemes  lowercased schemes
     */
    public static function isOneOf(string $url, array $schemes): bool
    {
        return in_array(self::of($url), $schemes, true);
    }
}

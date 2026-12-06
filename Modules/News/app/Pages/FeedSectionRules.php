<?php

namespace Modules\News\Pages;

/**
 * What a feed section of a page needs across its fields, as the news tab sections did: the feed's
 * own order only with exactly one feed, and a header link only with both text and address.
 */
final class FeedSectionRules
{
    public const string SET = 'feed_section';

    /**
     * @param  array<string, mixed>  $values  the row's values as they will be stored
     * @return array<string, list<string>>
     */
    public function __invoke(array $values): array
    {
        $errors = [];

        if (($values['manual_order'] ?? false) === true && count((array) ($values['feeds'] ?? [])) !== 1) {
            $errors['manual_order'][] = 'Die eigene Reihenfolge gibt es nur für Bereiche mit einem Feed.';
        }

        $hasLinkTitle = isset($values['link_title']);
        $hasLinkUrl = isset($values['link_url']);

        if ($hasLinkUrl && ! $hasLinkTitle) {
            $errors['link_title'][] = 'Ein Link braucht einen Text.';
        }

        if ($hasLinkTitle && ! $hasLinkUrl) {
            $errors['link_url'][] = 'Ein Link braucht eine Adresse.';
        }

        return $errors;
    }
}

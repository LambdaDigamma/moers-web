<?php

namespace App\Festival;

/**
 * The news feeds the festival started with. The v1 endpoints still list festival news from
 * exactly these; the v2 news tab and the festival page slugs use the feeds the festival
 * organisation owns, and the Instagram importer writes into the Instagram feed.
 */
enum FestivalFeed: string
{
    case News = 'moers-festival-news';
    case Instagram = 'moers-festival-instagram';
    case Featured = 'moers-festival-featured';
    case Recaps = 'moers-festival-recaps';

    /**
     * @return list<string>
     */
    public static function identifiers(): array
    {
        return array_column(self::cases(), 'value');
    }
}

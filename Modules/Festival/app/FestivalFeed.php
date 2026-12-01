<?php

namespace Modules\Festival;

/**
 * The news feeds of the festival. Posts in any of them are festival news: they get a festival
 * page slug and appear in the festival apps.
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

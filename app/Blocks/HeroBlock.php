<?php

namespace App\Blocks;

class HeroBlock extends Block
{
    public static string $headerKey = 'header';

    public static function typeIdentifier()
    {
        return 'hero';
    }

    public static function mediaCollectionNames(): array
    {
        return [
            self::$headerKey,
        ];
    }
}

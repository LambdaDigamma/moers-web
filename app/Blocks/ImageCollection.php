<?php

namespace App\Blocks;

class ImageCollection extends Block
{
    public static string $imagesKey = 'images';

    public static function typeIdentifier()
    {
        return 'image-collection';
    }

    public static function mediaCollectionNames(): array
    {
        return [
            self::$imagesKey,
        ];
    }
}

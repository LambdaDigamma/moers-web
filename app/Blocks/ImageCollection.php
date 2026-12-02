<?php

namespace App\Blocks;

use App\Models\PageBlock;
use Spatie\MediaLibraryPro\Rules\Concerns\ValidatesMedia;

class ImageCollection extends Block
{
    use ValidatesMedia;

    public static string $imagesKey = PageBlock::IMAGE_COLLECTION_MEDIA;

    public static function typeIdentifier()
    {
        return PageBlock::IMAGE_COLLECTION_TYPE;
    }

    public function mediaCollectionRules()
    {
        return [
            self::$imagesKey => $this
                ->validateMultipleMedia()
                ->minItems(0)
                ->maxItems(3)
                ->extension(['png', 'jpg', 'jpeg', 'webp'])
                ->maxItemSizeInKb(1024),
        ];
    }

    public static function mediaCollectionNames()
    {
        return [
            self::$imagesKey,
        ];
    }
}

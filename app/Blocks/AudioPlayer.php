<?php

namespace App\Blocks;

class AudioPlayer extends Block
{
    public static function typeIdentifier()
    {
        return 'audio-player';
    }

    public static string $audioFileKey = 'audio_file';

    public static function mediaCollectionNames(): array
    {
        return [
            self::$audioFileKey,
        ];
    }
}

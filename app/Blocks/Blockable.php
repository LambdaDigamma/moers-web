<?php

namespace App\Blocks;

interface Blockable
{
    public static function typeIdentifier();

    public static function mediaCollectionNames(): array;
}

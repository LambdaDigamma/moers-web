<?php

namespace Modules\News\Pages\Blocks;

/**
 * A block of a delivered page, as the apps draw it. `id` is the row id, the block's identity.
 */
interface PageBlock
{
    public function type(): PageBlockType;
}

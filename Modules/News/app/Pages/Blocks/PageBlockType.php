<?php

namespace Modules\News\Pages\Blocks;

/**
 * The `type` of a block of a delivered page (the PageBlock discriminator of the festival API). A
 * new case comes with a new API version and a DropPageBlocks change, as clients reject block
 * types they do not know.
 */
enum PageBlockType: string
{
    case Section = 'section';
    case Text = 'text';
    case Banner = 'banner';
}

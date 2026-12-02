<?php

namespace Modules\Festival\Content;

/**
 * The `type` of a block in a body (the ContentBlock discriminator). A new case comes with a new
 * API version, as clients reject block types they do not know.
 */
enum ContentBlockType: string
{
    case Text = 'text';
    case Image = 'image';
    case Gallery = 'gallery';
    case Video = 'video';
    case Quote = 'quote';
    case Link = 'link';
}

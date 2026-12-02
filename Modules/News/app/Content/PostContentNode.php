<?php

namespace Modules\News\Content;

/**
 * The typed nodes the post editor places at the top level of a body
 * (resources/js/components/post-content-nodes.tsx).
 */
enum PostContentNode: string
{
    case Image = 'imageBlock';
    case Gallery = 'galleryBlock';
    case Video = 'videoBlock';
    case Quote = 'quoteBlock';
    case Link = 'linkBlock';
}

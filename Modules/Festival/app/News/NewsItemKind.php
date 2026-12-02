<?php

namespace Modules\Festival\News;

/**
 * What a post in the news tab is, which decides how the apps open it. A new case comes with a
 * new API version, as clients reject kinds they do not know.
 */
enum NewsItemKind: string
{
    case Article = 'article';
    case Video = 'video';
    case Instagram = 'instagram';
}

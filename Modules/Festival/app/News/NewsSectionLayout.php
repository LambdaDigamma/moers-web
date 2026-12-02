<?php

namespace Modules\Festival\News;

use App\Models\Media;
use Modules\News\Models\Post;
use Modules\News\PostVideo;

/**
 * How the apps draw a section of the news tab, and so which posts it can show.
 */
enum NewsSectionLayout: string
{
    /** Large cards that page horizontally; needs a picture. */
    case Hero = 'hero';

    /** A row of clips that play in place; needs a video. */
    case Videos = 'videos';

    /** Rows with a title and a small picture. */
    case List = 'list';

    /** Square picture tiles; needs a picture. */
    case Grid = 'grid';

    /**
     * Whether the layout can draw the post: it has the video (PostVideo) or the header picture
     * that the item's `video` and `image` are made of. This is the only rule; sections take
     * their posts by it.
     */
    public function shows(Post $post): bool
    {
        return match ($this) {
            self::Videos => PostVideo::of($post) !== null,
            self::Hero, self::Grid => self::isImage($post->getFirstMedia(Post::HEADER_COLLECTION)),
            self::List => true,
        };
    }

    private static function isImage(mixed $media): bool
    {
        return $media instanceof Media && $media->isImage();
    }
}

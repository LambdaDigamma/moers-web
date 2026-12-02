<?php

namespace Modules\News\NewsTab;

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

    /**
     * The layout's name in the CMS.
     */
    public function label(): string
    {
        return match ($this) {
            self::Hero => 'Große Karten',
            self::Videos => 'Videos',
            self::List => 'Liste',
            self::Grid => 'Bilderraster',
        };
    }

    /**
     * What the layout looks like in the apps and which posts it shows, for the CMS.
     */
    public function description(): string
    {
        return match ($this) {
            self::Hero => 'Große Karten zum Wischen. Zeigt nur Beiträge mit Titelbild.',
            self::Videos => 'Eine Reihe Videos, die direkt abspielen. Zeigt nur Beiträge mit Video.',
            self::List => 'Zeilen mit Titel und kleinem Bild. Zeigt alle Beiträge.',
            self::Grid => 'Quadratische Bildkacheln. Zeigt nur Beiträge mit Titelbild.',
        };
    }

    private static function isImage(mixed $media): bool
    {
        return $media instanceof Media && $media->isImage();
    }
}

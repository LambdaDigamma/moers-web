<?php

namespace Modules\Festival\News;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Modules\News\Models\Post;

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
     * Limits a post query to the posts this layout can show.
     */
    public function constrain(Builder $posts): Builder
    {
        return match ($this) {
            self::Videos => $posts->where(fn (Builder $query) => $query
                ->whereHas('media', fn (Builder $media) => $media->where('collection_name', Post::VIDEO_COLLECTION))
                ->orWhereNotNull('extras->video')),
            self::Hero, self::Grid => $posts->whereHas('media', fn (Builder $media) => $media->where('collection_name', Post::HEADER_COLLECTION)),
            self::List => $posts,
        };
    }
}

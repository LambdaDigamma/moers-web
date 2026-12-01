<?php

namespace Modules\Festival\News;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Modules\Festival\Http\Resources\ImageResource;
use Modules\Festival\Http\Resources\VideoResource;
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
     * Whether the layout can draw the post: decided by the same rules that produce the item's
     * `video` and `image`.
     */
    public function shows(Post $post): bool
    {
        return match ($this) {
            self::Videos => VideoResource::ofPost($post) !== null,
            self::Hero, self::Grid => ImageResource::fromMedia($post->getFirstMedia(Post::HEADER_COLLECTION)) !== null,
            self::List => true,
        };
    }

    /**
     * Limits a post query to candidates for `shows()`, so the database does most of the work.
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

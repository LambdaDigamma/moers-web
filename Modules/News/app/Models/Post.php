<?php

namespace Modules\News\Models;

use App\Models\Page;
use App\Traits\SerializeMedia;
use App\Traits\SerializeTranslations;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LaravelArchivable\Archivable;
use LaravelPublishable\Publishable;
use Modules\News\Database\Factories\PostFactory;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Post',
    required: ['id', 'title', 'cta'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'summary', type: 'string', nullable: true),
        new OA\Property(property: 'slug', type: 'string', nullable: true),
        new OA\Property(property: 'page_id', type: 'integer', nullable: true),
        new OA\Property(property: 'external_href', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'extras', description: 'Free-form extra attributes.', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'archived_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'cta', type: 'string', description: 'The call to action of the post.', example: 'read'),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/Media')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/MediaCollections'),
        new OA\Property(
            property: 'publication',
            description: 'How the post is placed in the feed. Only present when loaded through a feed.',
            required: ['feed_id', 'post_id', 'order'],
            properties: [
                new OA\Property(property: 'feed_id', type: 'integer'),
                new OA\Property(property: 'post_id', type: 'integer'),
                new OA\Property(property: 'order', type: 'integer'),
                new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
            ],
            type: 'object',
        ),
    ],
    type: 'object',
)]
class Post extends Model implements HasMedia
{
    use Archivable;
    use HasFactory;
    use InteractsWithMedia;
    use Publishable;
    use SerializeMedia;
    use SerializeTranslations;
    use SoftDeletes;

    public const PHONE_CONVERSION = 'phone';

    /**
     * Pictures placed in the body by the image and gallery nodes of the editor.
     */
    public const CONTENT_IMAGES_COLLECTION = 'content_images';

    /**
     * Collections only the typed news endpoints serve. They are left out of the plain model
     * JSON of the older endpoints: app versions in the stores decode every media of a post and
     * fail on the whole list when one has a type they do not know, such as a video.
     */
    public const APP_ONLY_COLLECTIONS = ['video', 'video_poster', self::CONTENT_IMAGES_COLLECTION];

    protected $table = 'posts';

    protected $guarded = ['*', 'id'];

    public array $translatable = ['title', 'summary', 'slug', 'external_href'];

    protected $appends = ['cta'];

    protected $casts = [
        'extras' => AsCollection::class,
    ];

    // MARK: - Relations -

    public function feeds(): BelongsToMany
    {
        return $this
            ->belongsToMany(Feed::class, 'publications', 'post_id', 'feed_id')
            ->as('publication')
            ->using(Publication::class)
            ->orderByPivot('order');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }

    // MARK: - Media -

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('header')
            ->singleFile()
            ->withResponsiveImages()
            ->registerMediaConversions(function (Media $media) {
                $this
                    ->addMediaConversion('opengraph')
                    ->width(1200)
                    ->height(630);
                $this->addPhoneConversion();
            });

        $this->addMediaCollection(self::CONTENT_IMAGES_COLLECTION)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->registerMediaConversions(function (Media $media) {
                $this->addPhoneConversion();
            });

        $this->addMediaCollection('video')
            ->singleFile()
            ->acceptsMimeTypes(['video/mp4', 'video/quicktime']);

        $this->addMediaCollection('video_poster')
            ->singleFile()
            ->registerMediaConversions(function (Media $media) {
                $this->addPhoneConversion();
            });
    }

    /**
     * The picture apps load: at most 1200 px wide, never upscaled.
     * Its real size is stored on the media by StoreMediaDimensions.
     */
    private function addPhoneConversion(): void
    {
        $this
            ->addMediaConversion(self::PHONE_CONVERSION)
            ->fit(Fit::Max, 1200, 2400);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this
            ->addMediaConversion('preview')
            ->crop(300, 300)
            ->nonQueued();
    }

    // MARK: - Scopes -

    /**
     * Orders the query with a chronological published date.
     * Events without a start date go last.
     */
    public function scopeChronological(Builder $query): Builder
    {
        if (config('database.default') === 'pgsql') {
            return $query
                ->orderByRaw('published_at ASC NULLS LAST');
        } else {
            return $query
                ->orderByRaw('-published_at ASC');
        }
    }

    /**
     * Orders the query newest first. Posts without a published date go last.
     */
    public function scopeNewestFirst(Builder $query): Builder
    {
        if (config('database.default') === 'pgsql') {
            return $query->orderByRaw('published_at DESC NULLS LAST');
        }

        return $query->orderByDesc('published_at');
    }

    // MARK: - Accessors and Mutators -

    public function getCtaAttribute()
    {
        return $this->extras ? $this->extras->get('cta', 'read') : 'read';
    }

    public function setCtaAttribute($value): void
    {
        if ($this->extras) {
            $this->extras->put('cta', $value);
        } else {
            $this->extras = collect(['cta' => $value]);
        }
    }

    public function toArray(): array
    {
        $attributes = parent::toArray();
        $legacyMedia = $this->media
            ->reject(fn (Media $media): bool => in_array($media->collection_name, self::APP_ONLY_COLLECTIONS, true))
            ->values();

        if (array_key_exists('media', $attributes)) {
            $attributes['media'] = $legacyMedia->toArray();
        }

        return array_merge(
            $attributes,
            [
                'media_collections' => $legacyMedia
                    ->filter(fn (Media $media): bool => $media->existsOnDisk())
                    ->groupBy('collection_name')
                    ->toArray(),
            ],
            $this->serializeTranslations(),
        );
    }

    public static function newFactory(): PostFactory
    {
        return PostFactory::new();
    }
}

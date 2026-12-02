<?php

namespace Modules\Locations\Models;

use App\Models\Page;
use App\Traits\RegistersPhoneConversion;
use App\Traits\SerializeMedia;
use App\Traits\SerializeTranslations;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Events\Models\Event;
use Modules\Locations\Database\factories\LocationFactory;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use OpenApi\Attributes as OA;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[OA\Schema(
    schema: 'Location',
    required: ['id', 'name'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'lat', type: 'number', nullable: true),
        new OA\Property(property: 'lng', type: 'number', nullable: true),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'street_name', type: 'string', nullable: true),
        new OA\Property(property: 'street_number', type: 'string', nullable: true),
        new OA\Property(property: 'address_addition', type: 'string', nullable: true),
        new OA\Property(property: 'postalcode', type: 'string', nullable: true),
        new OA\Property(property: 'postal_town', type: 'string', nullable: true),
        new OA\Property(property: 'country_code', type: 'string', nullable: true),
        new OA\Property(property: 'opening_hours', description: 'Free-form opening hours.', nullable: true),
        new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string'), nullable: true),
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'phone', type: 'string', nullable: true),
        new OA\Property(property: 'extras', type: 'object', additionalProperties: true, nullable: true),
        new OA\Property(property: 'validated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'media', type: 'array', items: new OA\Items(ref: '#/components/schemas/Media')),
        new OA\Property(property: 'media_collections', ref: '#/components/schemas/MediaCollections'),
    ],
    type: 'object',
)]
class Location extends Model implements HasMedia
{
    use BelongsToOrganisation;
    use HasFactory;
    use InteractsWithMedia;
    use RegistersPhoneConversion;
    use SerializeMedia;
    use SerializeTranslations;
    use SoftDeletes;

    protected $table = 'locations';

    protected $guarded = ['*', 'id'];

    public const string HEADER_MEDIA_COLLECTION = 'header';

    protected array $translatable = ['name', 'tags'];

    protected $casts = [
        'tags' => 'array',
        'extras' => 'array',
        'validated_at' => 'datetime',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id', 'id', 'mm_pages');
    }

    public function events(): Location|HasMany
    {
        return $this->hasMany(related: Event::class, foreignKey: 'place_id', localKey: 'id');
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where('name', 'like', '%'.$search.'%')
                ->orWhere('street_name', 'like', '%'.$search.'%');
        })->when($filters['trashed'] ?? null, function ($query, $trashed) {
            if ($trashed === 'with') {
                $query->withTrashed();
            } elseif ($trashed === 'only') {
                $query->onlyTrashed();
            }
        });
    }

    public function scopeValidated($query)
    {
        return $query->where('validated_at', '!=', null);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::HEADER_MEDIA_COLLECTION)
            ->withResponsiveImages()
            ->registerMediaConversions(function (Media $media) {
                $this->addPhoneConversion();
                $this
                    ->addMediaConversion('opengraph')
                    ->width(1200)
                    ->height(630);
            });
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this
            ->addMediaConversion('preview')
            ->crop(300, 300)
            ->nonQueued();
    }

    public function jsonLd(): array
    {
        return [
            '@type' => 'Place',
            'name' => $this->name,
            'latitude' => $this->lat,
            'longitude' => $this->lng,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => ($this->street_name ?? '').' '.($this->street_number ?? ''),
                'addressLocality' => $this->postal_town,
                'postalCode' => $this->postalcode,
                'addressCountry' => $this->country_code,
            ],
        ];
    }

    public static function newFactory(): LocationFactory
    {
        return LocationFactory::new();
    }

    public function toArray(): array
    {
        $attributes = parent::toArray();

        return array_merge(
            $attributes,
            $this->serializeTranslations(),
            $this->serializeMediaCollections(),
        );
    }
}

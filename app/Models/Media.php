<?php

namespace App\Models;

use App\Traits\SerializeTranslations;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;
use Throwable;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Media',
    description: 'A file of the media library.',
    required: ['id', 'collection_name', 'name', 'file_name', 'full_url'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'model_type', type: 'string'),
        new OA\Property(property: 'model_id', type: 'integer'),
        new OA\Property(property: 'uuid', type: 'string', format: 'uuid', nullable: true),
        new OA\Property(property: 'collection_name', type: 'string'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'file_name', type: 'string'),
        new OA\Property(property: 'mime_type', type: 'string', nullable: true),
        new OA\Property(property: 'disk', type: 'string'),
        new OA\Property(property: 'conversions_disk', type: 'string', nullable: true),
        new OA\Property(property: 'size', type: 'integer', description: 'The file size in bytes.'),
        new OA\Property(property: 'manipulations', description: 'Free-form image manipulations.'),
        new OA\Property(property: 'custom_properties', type: 'object', additionalProperties: true),
        new OA\Property(property: 'alt', type: 'string', nullable: true),
        new OA\Property(property: 'credits', type: 'string', nullable: true),
        new OA\Property(property: 'caption', type: 'string', nullable: true),
        new OA\Property(property: 'generated_conversions', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'boolean')),
        new OA\Property(property: 'responsive_images', description: 'Free-form responsive image variants, keyed by conversion.'),
        new OA\Property(property: 'order_column', type: 'integer', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'srcset', type: 'string', nullable: true),
        new OA\Property(property: 'full_url', type: 'string', format: 'uri'),
        new OA\Property(property: 'responsive_width', type: 'integer', nullable: true),
        new OA\Property(property: 'responsive_height', type: 'integer', nullable: true),
        new OA\Property(property: 'preview_url', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'MediaCollections',
    description: 'The media of a model, keyed by collection name.',
    type: 'object',
    additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(ref: '#/components/schemas/Media')),
)]
class Media extends BaseMedia
{
    /**
     * The conversion apps load; see App\Traits\RegistersPhoneConversion.
     */
    public const string PHONE_CONVERSION = 'phone';

    use SerializeTranslations;

    protected array $translatable = ['alt', 'credits', 'caption'];

    protected $guarded = ['*', 'id'];

    protected $appends = ['srcset', 'full_url', 'responsive_width', 'responsive_height', 'preview_url'];

    /**
     * @var array<string, bool>
     */
    protected array $storageExistence = [];

    public function existsOnDisk(string $conversionName = ''): bool
    {
        if ($conversionName !== '' && ! $this->hasGeneratedConversion($conversionName)) {
            return false;
        }

        $diskName = $conversionName === ''
            ? $this->disk
            : ($this->conversions_disk ?: $this->disk);

        try {
            $path = $this->getPathRelativeToRoot($conversionName);
            $cacheKey = $diskName.'|'.$path;

            if (array_key_exists($cacheKey, $this->storageExistence)) {
                return $this->storageExistence[$cacheKey];
            }

            return $this->storageExistence[$cacheKey] = Storage::disk($diskName)->exists($path);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function getUrl(string $conversionName = ''): string
    {
        if (! $this->existsOnDisk($conversionName)) {
            return '';
        }

        return parent::getUrl($conversionName);
    }

    /**
     * The absolute URL of the file or a generated conversion, trusting the database instead of
     * asking the storage whether the file exists.
     */
    public function storedFullUrl(string $conversionName = ''): string
    {
        return url(parent::getUrl($conversionName));
    }

    public function getFullUrl(string $conversionName = ''): string
    {
        $url = $this->getUrl($conversionName);

        return $url === '' ? '' : url($url);
    }

    /**
     * Whether the file is a picture, which the apps can show as an image.
     */
    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query->when($filters['search'] ?? null, function ($query, $search) {
            $query
                ->where('uuid', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('file_name', 'like', '%'.$search.'%');
        });
    }

    // MARK: - Attributes -

    protected function srcset(): Attribute
    {
        return Attribute::get(fn () => $this->getSrcset());
    }

    protected function fullUrl(): Attribute
    {
        return Attribute::get(fn () => $this->getFullUrl());
    }

    protected function responsiveWidth(): Attribute
    {
        return Attribute::get(fn () => $this->hasResponsiveImages()
            ? $this->responsiveImages()->files->first()->width()
            : null);
    }

    protected function previewUrl(): Attribute
    {
        return Attribute::get(fn () => $this->hasGeneratedConversion('preview')
            ? $this->getUrl('preview')
            : '');
    }

    protected function responsiveHeight(): Attribute
    {
        return Attribute::get(fn () => $this->hasResponsiveImages()
            ? $this->responsiveImages()->files->first()->height()
            : null);
    }
}

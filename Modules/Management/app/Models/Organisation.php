<?php

namespace Modules\Management\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Locations\Models\Location;
use Modules\Management\Database\Factories\OrganisationFactory;
use Modules\Management\Exceptions\MissingContentOwner;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Organisation extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;
    use SoftDeletes;

    protected $table = 'organisations';

    protected $fillable = [
        'name',
        'description',
        'slug',
        'email',
        'phone',
        'website_url',
        'street',
        'postcode',
        'city',
        'external_source',
        'external_id',
        'external_url',
    ];

    public const LOGO_COLLECTION = 'logo';

    protected $appends = ['header_path', 'logo_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_listed' => 'boolean',
        ];
    }

    /**
     * The organisations that appear publicly (directory, organisers, organiser matching).
     */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_listed'), true);
    }

    /**
     * The ids of the organisations that do not appear publicly, read once per request.
     *
     * @return list<int>
     */
    public static function unlistedIds(): array
    {
        return once(fn (): array => self::query()->where('is_listed', false)->pluck('id')->all());
    }

    protected static function newFactory(): OrganisationFactory
    {
        return OrganisationFactory::new();
    }

    /**
     * The organisation of the moers festival, which owns the festival's content.
     *
     * @throws MissingContentOwner
     */
    public static function festival(): self
    {
        return self::configuredOwner('cms.festival_organisation');
    }

    /**
     * The city organisation, which owns city-wide content and content without another owner.
     *
     * @throws MissingContentOwner
     */
    public static function city(): self
    {
        return self::configuredOwner('cms.city_organisation');
    }

    /**
     * @throws MissingContentOwner
     */
    private static function configuredOwner(string $configKey): self
    {
        $slug = (string) config($configKey);

        return self::query()->where('slug', $slug)->first()
            ?? throw MissingContentOwner::forSlug($slug, $configKey);
    }

    /**
     * The members of this organisation; the pivot is available as `membership`.
     */
    public function users(): BelongsToMany
    {
        return $this
            ->belongsToMany(User::class)
            ->using(OrganisationMembership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganisationInvitation::class);
    }

    public function mainGroup(): HasOne
    {
        return $this->hasOne(Group::class);
    }

    //    public function entry(): BelongsTo
    //    {
    //        return $this->belongsTo(Entry::class);
    //    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    protected function headerPath(): Attribute
    {
        return Attribute::get(fn () => $this->getFirstMedia('header')?->getUrl());
    }

    protected function logoPath(): Attribute
    {
        return Attribute::get(fn () => $this->getFirstMedia(self::LOGO_COLLECTION)?->getUrl());
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::LOGO_COLLECTION)->singleFile();
    }

    // MARK: - Scopes -

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where('name', 'like', '%'.$search.'%');
            })->when($filters['trashed'] ?? null, function ($query, $trashed) {
                if ($trashed === 'with') {
                    $query->withTrashed();
                } elseif ($trashed === 'only') {
                    $query->onlyTrashed();
                }
            });
    }
}

<?php

namespace Modules\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Content\Database\Factories\EntryFactory;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use Modules\Management\Models\Concerns\HasAuthor;

/**
 * An entry of a content collection in one site. A localization points at its origin and stores
 * only the fields it overrides; EntryInheritance merges the values. Write through
 * EntryRepository (or EntryRevisions), which validates the values and checks `version`.
 *
 * @property string $id
 * @property int $organisation_id
 * @property int|null $created_by
 * @property string $site
 * @property string|null $origin_id
 * @property bool $published
 * @property string|null $slug
 * @property string|null $uri
 * @property Carbon|null $date
 * @property int|null $order
 * @property string $collection
 * @property string $blueprint
 * @property array<string, mixed> $data
 * @property int $version
 */
class Entry extends Model
{
    /** @use HasFactory<EntryFactory> */
    use BelongsToOrganisation, HasAuthor, HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'organisation_id',
        'site',
        'origin_id',
        'published',
        'slug',
        'uri',
        'date',
        'order',
        'collection',
        'blueprint',
        'data',
        'version',
    ];

    protected $attributes = [
        'data' => '[]',
        'version' => 1,
        'published' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published' => 'boolean',
            'date' => 'datetime',
            'order' => 'integer',
            'data' => 'array',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'origin_id');
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function localizations(): HasMany
    {
        return $this->hasMany(Entry::class, 'origin_id');
    }

    public function isLocalization(): bool
    {
        return $this->origin_id !== null;
    }

    protected static function newFactory(): EntryFactory
    {
        return EntryFactory::new();
    }
}

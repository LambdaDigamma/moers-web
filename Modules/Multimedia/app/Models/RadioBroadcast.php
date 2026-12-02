<?php

namespace Modules\Multimedia\Models;

use App\Traits\SerializeTranslations;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use Modules\Multimedia\Database\Factories\RadioBroadcastFactory;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RadioBroadcast',
    required: ['id', 'uid'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'uid', type: 'string'),
        new OA\Property(property: 'title', type: 'string', nullable: true),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'attach', type: 'string', description: 'An attached file, e.g. a recording.', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
class RadioBroadcast extends Model
{
    use BelongsToOrganisation;
    use HasFactory;
    use SerializeTranslations;

    public array $translatable = ['title', 'description'];

    public $fillable = ['title', 'description', 'starts_at', 'ends_at', 'uid', 'url', 'attach', 'organisation_id'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /**
     * Orders the query with a chronological start date.
     * Radio broadcasts without a start date go last.
     */
    public function scopeChronological(Builder $query): Builder
    {
        if (config('database.default') === 'pgsql') {
            return $query
                ->orderByRaw('published_at ASC NULLS LAST');
        } else {
            return $query
                ->orderByRaw('-published_at DESC');
        }
    }

    /**
     * Returns all events that have a start date greater than today.
     */
    public function scopeFuture(Builder $query): Builder
    {
        return $query
            ->whereDate('starts_at', '>=', now()->toDateString())
            ->orWhere('starts_at', '=', null);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query
            ->where('starts_at', '>=', now()->toDateString())
            ->orWhere('starts_at', '=', null);
    }

    public function scopePast(Builder $query): Builder
    {
        return $query
            ->where('starts_at', '<=', now()->toDateString());
    }

    protected static function newFactory(): RadioBroadcastFactory
    {
        return RadioBroadcastFactory::new();
    }
}

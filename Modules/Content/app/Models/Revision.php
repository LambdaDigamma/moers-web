<?php

namespace Modules\Content\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Content\Enums\RevisionAction;

/**
 * A revision or the working copy of an entry in one site, found by `key`
 * (`collections/{collection}/{site}/{entry id}`). `attributes` holds `{id, slug, published, data}`.
 *
 * @property int $id
 * @property string $key
 * @property RevisionAction $action
 * @property int|null $user
 * @property string|null $message
 * @property array{id: string, slug: string|null, published: bool, data: array<string, mixed>} $attributes
 */
class Revision extends Model
{
    protected $fillable = ['key', 'action', 'user', 'message', 'attributes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => RevisionAction::class,
            'attributes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user');
    }
}

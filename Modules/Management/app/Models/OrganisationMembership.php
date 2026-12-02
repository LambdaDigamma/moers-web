<?php

namespace Modules\Management\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Modules\Management\Database\Factories\OrganisationMembershipFactory;
use Modules\Management\Enums\OrganisationRole;

/**
 * A user's membership in an organisation (a row of organisation_user).
 * The role on this row is the only source of the user's rights in that organisation.
 *
 * @property int $organisation_id
 * @property int $user_id
 * @property OrganisationRole $role
 */
class OrganisationMembership extends Pivot
{
    use HasFactory;

    protected $table = 'organisation_user';

    public $timestamps = true;

    /**
     * The keys that identify a row when a membership is saved or deleted on its own,
     * not through a relation (the table has no id column).
     */
    public $foreignKey = 'organisation_id';

    public $relatedKey = 'user_id';

    protected $fillable = [
        'organisation_id',
        'user_id',
        'role',
    ];

    protected $attributes = [
        'role' => 'viewer',
    ];

    protected function casts(): array
    {
        return [
            'role' => OrganisationRole::class,
        ];
    }

    protected static function newFactory(): OrganisationMembershipFactory
    {
        return OrganisationMembershipFactory::new();
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithRole(Builder $query, OrganisationRole $role): Builder
    {
        return $query->where('role', $role->value);
    }
}

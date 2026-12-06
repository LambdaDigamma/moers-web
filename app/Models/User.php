<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationMembership;
use Silber\Bouncer\Database\HasRolesAndAbilities;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasRolesAndAbilities, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->can('access:admin')
            || $this->can('access-admin')
            || $this->isA('admin')
            || $this->isA('superadmin');
    }

    /**
     * The organisations this user is a member of; the pivot is available as `membership`.
     */
    public function organisations(): BelongsToMany
    {
        return $this
            ->belongsToMany(Organisation::class)
            ->using(OrganisationMembership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public function belongsToOrganisation(Organisation $organisation): bool
    {
        return $this->memberships()->where('organisation_id', $organisation->id)->exists();
    }

    /**
     * Uses the loaded memberships when a caller loaded them to check many items at once (the
     * public news list); otherwise asks the database.
     */
    public function membershipIn(Organisation $organisation): ?OrganisationMembership
    {
        if ($this->relationLoaded('memberships')) {
            return $this->memberships->firstWhere('organisation_id', $organisation->id);
        }

        return $this->memberships()->where('organisation_id', $organisation->id)->first();
    }

    /**
     * The user's role in the organisation, or null if they are not a member.
     * Platform admins have no role unless they are members, but every ability.
     */
    public function roleIn(Organisation $organisation): ?OrganisationRole
    {
        return $this->membershipIn($organisation)?->role;
    }

    public function hasAbilityIn(Organisation $organisation, OrganisationAbility $ability): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->roleIn($organisation)?->grants($ability) ?? false;
    }

    /**
     * @return list<OrganisationAbility>
     */
    public function abilitiesIn(Organisation $organisation): array
    {
        if ($this->isAdmin()) {
            return OrganisationAbility::cases();
        }

        return $this->roleIn($organisation)?->abilities() ?? [];
    }

    protected static function newFactory(): Factory|UserFactory
    {
        return UserFactory::new();
    }
}

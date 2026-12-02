<?php

namespace Modules\Management\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Management\Database\Factories\OrganisationInvitationFactory;
use Modules\Management\Enums\OrganisationRole;

/**
 * An invitation for an email address to join an organisation with a role.
 * Only the SHA-256 hash of the token is stored; the plain token exists only
 * in the link that was mailed, so a new link means a new token.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $email
 * @property OrganisationRole $role
 * @property string $token
 * @property ?int $invited_by
 * @property Carbon $expires_at
 * @property ?Carbon $accepted_at
 */
class OrganisationInvitation extends Model
{
    use HasFactory;

    public const VALID_FOR_DAYS = 7;

    protected $fillable = [
        'organisation_id',
        'email',
        'role',
        'invited_by',
    ];

    protected $hidden = [
        'token',
    ];

    protected function casts(): array
    {
        return [
            'role' => OrganisationRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    protected static function newFactory(): OrganisationInvitationFactory
    {
        return OrganisationInvitationFactory::new();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token', self::hashToken($token))->first();
    }

    /**
     * Gives the invitation a new token and expiry and returns the plain token.
     * Earlier links stop working. The model still has to be saved.
     */
    public function issueToken(): string
    {
        $token = Str::random(64);

        $this->token = self::hashToken($token);
        $this->expires_at = now()->addDays(self::VALID_FOR_DAYS);

        return $token;
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }

    public function isFor(User $user): bool
    {
        return Str::lower($user->email) === Str::lower($this->email);
    }

    /**
     * Invitations that were not accepted yet, whether expired or not.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('accepted_at');
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => Str::lower(trim($value)));
    }
}

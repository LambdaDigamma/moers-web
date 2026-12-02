<?php

namespace Modules\Management\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationInvitation;

/**
 * @extends Factory<OrganisationInvitation>
 */
class OrganisationInvitationFactory extends Factory
{
    protected $model = OrganisationInvitation::class;

    /**
     * The token is random and its plain value unknown; use withToken() when a test needs the link.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => OrganisationRole::Viewer,
            'token' => OrganisationInvitation::hashToken(fake()->unique()->sha256()),
            'expires_at' => now()->addDays(OrganisationInvitation::VALID_FOR_DAYS),
            'accepted_at' => null,
        ];
    }

    public function withToken(string $token): static
    {
        return $this->state(fn (): array => ['token' => OrganisationInvitation::hashToken($token)]);
    }

    public function role(OrganisationRole $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subDay()]);
    }

    public function accepted(): static
    {
        return $this->state(fn (): array => ['accepted_at' => now()]);
    }
}

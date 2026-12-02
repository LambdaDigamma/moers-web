<?php

namespace Modules\Management\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationMembership;

/**
 * @extends Factory<OrganisationMembership>
 */
class OrganisationMembershipFactory extends Factory
{
    protected $model = OrganisationMembership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'user_id' => User::factory(),
            'role' => OrganisationRole::Viewer,
        ];
    }

    public function role(OrganisationRole $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }

    public function owner(): static
    {
        return $this->role(OrganisationRole::Owner);
    }

    public function editor(): static
    {
        return $this->role(OrganisationRole::Editor);
    }

    public function author(): static
    {
        return $this->role(OrganisationRole::Author);
    }

    public function viewer(): static
    {
        return $this->role(OrganisationRole::Viewer);
    }

    public function between(Organisation $organisation, User $user): static
    {
        return $this->state(fn (): array => [
            'organisation_id' => $organisation->id,
            'user_id' => $user->id,
        ]);
    }
}

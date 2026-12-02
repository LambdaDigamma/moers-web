<?php

namespace Modules\Management\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationMembership;

class OrganisationFactory extends Factory
{
    protected $model = Organisation::class;

    public function definition(): array
    {
        $name = fake()->company;

        return [
            'name' => $name,
            'slug' => fake()->unique()->slug(3),
            'description' => fake()->sentence(20),
        ];
    }

    /**
     * Adds the given user as a member with the given role once the organisation exists.
     */
    public function withMember(User $user, OrganisationRole $role = OrganisationRole::Viewer): static
    {
        return $this->afterCreating(function (Organisation $organisation) use ($user, $role): void {
            OrganisationMembership::factory()->between($organisation, $user)->role($role)->create();
        });
    }

    public function withOwner(User $user): static
    {
        return $this->withMember($user, OrganisationRole::Owner);
    }
}

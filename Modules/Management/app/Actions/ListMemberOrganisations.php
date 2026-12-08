<?php

namespace Modules\Management\Actions;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Management\Models\Organisation;

/**
 * The organisations a user is a member of, with their role, for "Deine Organisationen".
 */
class ListMemberOrganisations
{
    /**
     * @return Collection<int, array{id: int, name: string, slug: string, logoPath: string|null, role: string, roleLabel: string}>
     */
    public function handle(User $user): Collection
    {
        $memberships = $user->memberships()->get()->keyBy('organisation_id');

        return Organisation::query()
            ->whereKey($memberships->keys())
            ->with('media')
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Organisation $organisation): array => [
                'id' => $organisation->id,
                'name' => $organisation->name,
                'slug' => $organisation->slug,
                'logoPath' => $organisation->logo_path,
                'role' => $memberships->get($organisation->id)->role->value,
                'roleLabel' => $memberships->get($organisation->id)->role->label(),
            ])
            ->values();
    }
}

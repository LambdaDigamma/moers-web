<?php

namespace Modules\Management\Actions;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Management\Models\Organisation;

/**
 * The organisations a user can open in the CMS: their memberships, or every
 * organisation for platform admins. Only what the switcher needs is returned.
 */
class ListCmsOrganisations
{
    /**
     * @return Collection<int, array{id: int, name: string, slug: string, role: ?string, roleLabel: ?string}>
     */
    public function handle(User $user): Collection
    {
        $memberships = $user->memberships()->get()->keyBy('organisation_id');

        $query = $user->isAdmin()
            ? Organisation::query()
            : Organisation::query()->whereKey($memberships->keys());

        return $query
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Organisation $organisation): array => [
                'id' => $organisation->id,
                'name' => $organisation->name,
                'slug' => $organisation->slug,
                'role' => $memberships->get($organisation->id)?->role->value,
                'roleLabel' => $memberships->get($organisation->id)?->role->label(),
            ]);
    }
}

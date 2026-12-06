<?php

namespace Modules\Management\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Models\Organisation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every /organisations/{organisation} page: an unlisted organisation is only found by its
 * members, and the page gets the organisation with the viewer's role and abilities there, which
 * decide which tabs and actions are shown. That is for the UI only; policies decide.
 *
 * Membership counts only with a verified email, as on the members-only pages: until then a
 * member sees the organisation like a guest.
 */
class OrganisationPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $organisation = $request->route('organisation');

        if (! $organisation instanceof Organisation) {
            return $next($request);
        }

        $user = $request->user()?->hasVerifiedEmail() ? $request->user() : null;

        if (! $organisation->is_listed && ! ($user?->can('view', $organisation) ?? false)) {
            abort(404);
        }

        Inertia::share('organisationAccess', fn (): array => $this->access($organisation, $user));

        return $next($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function access(Organisation $organisation, ?User $user): array
    {
        return [
            'organisation' => [
                'id' => $organisation->id,
                'name' => $organisation->name,
                'slug' => $organisation->slug,
                'description' => $organisation->description,
                'logoPath' => $organisation->logo_path,
            ],
            'role' => $user?->roleIn($organisation)?->toOption(),
            'abilities' => $user === null ? [] : array_map(
                fn (OrganisationAbility $ability): string => $ability->value,
                $user->abilitiesIn($organisation),
            ),
            'isPlatformAdmin' => $user?->isAdmin() ?? false,
        ];
    }
}

<?php

namespace Modules\Management\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Management\Actions\ListCmsOrganisations;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Models\Organisation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the organisation of a /cms/{organisation} route with the CMS layout:
 * the organisation, the user's role and abilities there (for showing or hiding
 * UI only; policies decide) and the organisations for the switcher.
 */
class ShareCmsContext
{
    public function __construct(private ListCmsOrganisations $listCmsOrganisations) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organisation = $request->route('organisation');
        $user = $request->user();

        if ($organisation instanceof Organisation && $user instanceof User) {
            Inertia::share('cms', fn (): array => $this->context($user, $organisation));
        }

        return $next($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function context(User $user, Organisation $organisation): array
    {
        $role = $user->roleIn($organisation);

        return [
            'organisation' => [
                'id' => $organisation->id,
                'name' => $organisation->name,
                'slug' => $organisation->slug,
                'logoPath' => $organisation->logo_path,
            ],
            'role' => $role?->toOption(),
            'abilities' => array_map(
                fn (OrganisationAbility $ability): string => $ability->value,
                $user->abilitiesIn($organisation),
            ),
            'isPlatformAdmin' => $user->isAdmin(),
            'organisations' => $this->listCmsOrganisations->handle($user)->values()->all(),
        ];
    }
}

<?php

namespace Modules\Management\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Modules\Management\Actions\ListCmsOrganisations;
use Modules\Management\Models\Organisation;

class CmsController extends Controller
{
    /**
     * The CMS entry: the user's organisations, or straight into the only one.
     */
    public function index(Request $request, ListCmsOrganisations $listCmsOrganisations): Response|RedirectResponse
    {
        $organisations = $listCmsOrganisations->handle($request->user());

        if ($organisations->count() === 1) {
            return redirect()->route('cms.dashboard', $organisations->first()['slug']);
        }

        return inertia('cms/index', [
            'organisations' => $organisations->values()->all(),
        ]);
    }

    public function dashboard(Organisation $organisation): Response
    {
        return inertia('cms/dashboard', [
            'memberCount' => $organisation->memberships()->count(),
        ]);
    }
}

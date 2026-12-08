<?php

namespace Modules\Management\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Management\Http\Requests\UpdateOrganisationSettingsRequest;
use Modules\Management\Models\Organisation;

/**
 * The organisation's own settings: name, description and contact details.
 * The slug is not editable, as public URLs and the APIs resolve organisations by it.
 */
class OrganisationSettingsController extends Controller
{
    public function edit(Organisation $organisation): Response
    {
        return inertia('organisations/settings', [
            'settings' => [
                'name' => $organisation->name,
                'slug' => $organisation->slug,
                'description' => $organisation->description,
                'email' => $organisation->email,
                'phone' => $organisation->phone,
                'website_url' => $organisation->website_url,
                'street' => $organisation->street,
                'postcode' => $organisation->postcode,
                'city' => $organisation->city,
                'logo_url' => $organisation->logo_path,
            ],
        ]);
    }

    public function update(UpdateOrganisationSettingsRequest $request, Organisation $organisation): RedirectResponse
    {
        $organisation->update($request->organisationAttributes());

        if ($request->boolean('remove_logo')) {
            $organisation->clearMediaCollection(Organisation::LOGO_COLLECTION);
        }

        if ($request->hasFile('logo')) {
            $organisation->addMedia($request->file('logo'))->toMediaCollection(Organisation::LOGO_COLLECTION);
        }

        Inertia::flash('success', 'Die Einstellungen wurden gespeichert.');

        return redirect()->route('organisations.settings.edit', $organisation);
    }
}

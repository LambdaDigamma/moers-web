<?php

namespace Modules\Events\Actions;

use Modules\Management\Models\Organisation;

/**
 * The festival organisation (config cms.festival_organisation), created when it is missing. A
 * migration creates it with the same attributes; the festival importer still makes sure of it.
 */
class CreateMoersFestivalOrganisationIfNeeded
{
    public function execute(): Organisation
    {
        $slug = (string) config('cms.festival_organisation');

        return Organisation::query()->firstOrCreate(['slug' => $slug], [
            'name' => 'moers festival',
            'description' => 'Jazzfestival für Musik, Miteinander, Freysinn und: Klangfriede!',
        ]);
    }
}

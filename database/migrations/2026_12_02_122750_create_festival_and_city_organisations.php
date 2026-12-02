<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Makes sure the two organisations that own content without another owner exist
 * (config/cms.php): the moers festival, with the attributes the festival importer gave it
 * (CreateMoersFestivalOrganisationIfNeeded), and the city organisation "Mein Moers".
 *
 * An existing organisation with the slug is kept as it is, and restored if it was soft
 * deleted, so the migration can run again. Rolling back keeps both: the festival
 * organisation predates this migration, and content may belong to either by then.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ensureOrganisation(config('cms.festival_organisation'), [
            'name' => 'moers festival',
            'description' => 'Jazzfestival für Musik, Miteinander, Freysinn und: Klangfriede!',
        ]);

        $this->ensureOrganisation(config('cms.city_organisation'), [
            'name' => 'Mein Moers',
            'description' => 'Inhalte für ganz Moers: Nachrichten, Veranstaltungen, Orte, Radio, Parken und Abfall.',
        ]);
    }

    public function down(): void {}

    /**
     * @param  array{name: string, description: string}  $attributes
     */
    private function ensureOrganisation(string $slug, array $attributes): void
    {
        $organisation = DB::table('organisations')->where('slug', $slug)->first();

        if ($organisation === null) {
            DB::table('organisations')->insert([
                ...$attributes,
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        if ($organisation->deleted_at !== null) {
            DB::table('organisations')->where('id', $organisation->id)->update(['deleted_at' => null, 'updated_at' => now()]);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether an organisation appears publicly: in the organisation directory, as an event's
 * organiser and as a match for imported organisers. The city organisation owns city-wide
 * content and the events without a known organiser, so it is not listed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->boolean('is_listed')->default(true);
        });

        DB::table('organisations')->where('slug', config('cms.city_organisation'))->update(['is_listed' => false]);
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('is_listed');
        });
    }
};

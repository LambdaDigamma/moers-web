<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns organisation_user into a membership table: every row gets a role
 * (see Modules\Management\Enums\OrganisationRole) and timestamps.
 *
 * Rows that exist before this migration become editors: bare membership used to
 * allow editing the organisation and creating its events. New rows default to
 * viewer. user_id becomes a bigint to match users.id, and the (organisation_id,
 * user_id) index, which was never unique, becomes a unique index after
 * duplicates are removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            DELETE FROM organisation_user AS duplicate
            USING organisation_user AS original
            WHERE duplicate.ctid > original.ctid
              AND duplicate.organisation_id = original.organisation_id
              AND duplicate.user_id = original.user_id
            SQL);

        Schema::table('organisation_user', function (Blueprint $table) {
            $table->dropIndex(['organisation_id', 'user_id']);
        });

        Schema::table('organisation_user', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->change();
            $table->string('role')->default('viewer');
            $table->timestamps();

            $table->unique(['organisation_id', 'user_id']);
        });

        DB::table('organisation_user')->update(['role' => 'editor']);
    }

    public function down(): void
    {
        Schema::table('organisation_user', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'user_id']);
            $table->dropColumn(['role', 'created_at', 'updated_at']);
        });

        Schema::table('organisation_user', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->change();
            $table->index(['organisation_id', 'user_id']);
        });
    }
};

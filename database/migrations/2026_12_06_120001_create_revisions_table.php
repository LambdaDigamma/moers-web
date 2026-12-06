<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisions and working copies of entries. `key` is `collections/{collection}/{site}/{entry id}`,
 * so every localization has its own history. The row with `action = working` is the entry's
 * working copy; there is at most one per key. `attributes` holds `{id, slug, published, data}`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->index();
            $table->string('action')->index();
            $table->foreignId('user')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message')->nullable();
            $table->jsonb('attributes');
            $table->timestamps();
        });

        DB::statement("CREATE UNIQUE INDEX revisions_working_copy_unique ON revisions (key) WHERE action = 'working'");
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};

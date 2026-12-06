<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entries of the content collections (pages). Every localization is an entry of its own, pointing
 * at its origin; `data` holds the values by field handle and, in a localization, only the fields
 * it overrides. `version` rises with every write, so a save against an older version is refused.
 *
 * Slugs are unique per organisation, collection and site, and a site holds at most one
 * localization of an origin. Both only count entries that are not soft deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('organisation_id')->index()->constrained('organisations')->restrictOnDelete();
            $table->string('site');
            $table->uuid('origin_id')->nullable()->index();
            $table->boolean('published')->default(false);
            $table->string('slug')->nullable();
            $table->string('uri')->nullable();
            $table->timestamp('date')->nullable();
            $table->integer('order')->nullable();
            $table->string('collection');
            $table->string('blueprint');
            $table->jsonb('data');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organisation_id', 'collection', 'site']);
        });

        Schema::table('entries', function (Blueprint $table): void {
            $table->foreign('origin_id')->references('id')->on('entries')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX entries_slug_unique ON entries (organisation_id, collection, site, slug) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX entries_origin_site_unique ON entries (origin_id, site) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('entries');
    }
};

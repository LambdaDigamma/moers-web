<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The assets organisations upload for their content (pages), one row per file. The file lies at
 * `organisations/{organisation}/{container}/{path}` on the container's disk; `meta` holds its
 * size, dimensions, mime type, editor data (alt, credits, focus) and the sizes of its presets.
 * `version` changes whenever the file is replaced, so URLs carrying it never serve an old copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets_meta', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->string('container');
            $table->string('folder')->default('');
            $table->string('basename');
            $table->string('filename');
            $table->string('extension');
            $table->string('path');
            $table->jsonb('meta');
            $table->uuid('version');
            $table->timestamps();

            $table->unique(['organisation_id', 'container', 'folder', 'basename']);
            $table->index(['organisation_id', 'container', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets_meta');
    }
};

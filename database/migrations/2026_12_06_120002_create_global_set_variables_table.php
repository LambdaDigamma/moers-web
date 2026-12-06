<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The values of a global set (such as `app_screens`) for one organisation and site. `version`
 * rises with every write, so a save against an older version is refused.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_set_variables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->string('handle');
            $table->string('locale');
            $table->jsonb('data');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['organisation_id', 'handle', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_set_variables');
    }
};

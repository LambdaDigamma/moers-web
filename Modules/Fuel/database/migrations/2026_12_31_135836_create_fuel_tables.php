<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_stations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('street');
            $table->string('house_number')->nullable();
            $table->string('post_code');
            $table->string('city');
            $table->double('latitude');
            $table->double('longitude');
            $table->timestampTz('last_seen_at');
        });

        Schema::create('fuel_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('station_id')->constrained('fuel_stations');
            $table->timestampTz('observed_at');
            $table->timestampTz('valid_until');
            $table->string('source', 12);
            $table->boolean('is_open')->nullable();
            $table->smallInteger('e5')->nullable();
            $table->smallInteger('e10')->nullable();
            $table->smallInteger('diesel')->nullable();
            $table->unique(['station_id', 'observed_at', 'source']);
            $table->index(['source', 'observed_at']);
            $table->index('observed_at');
        });

        Schema::create('fuel_import_days', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->integer('readings');
            $table->integer('unmatched');
            $table->timestampTz('imported_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_import_days');
        Schema::dropIfExists('fuel_readings');
        Schema::dropIfExists('fuel_stations');
    }
};

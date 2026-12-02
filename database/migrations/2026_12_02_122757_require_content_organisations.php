<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every content row has an owner once the backfill ran, so the owner becomes required. Events
 * no longer lose their organisation when it is deleted: like all other content, an organisation
 * that owns events cannot be deleted (organisations are soft deleted).
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $ownedTables = [
        'posts',
        'feeds',
        'locations',
        'mm_pages',
        'events',
        'tickets',
        'livestream_schedules',
        'radio_broadcasts',
        'parking_areas',
        'rubbish_streets',
        'trackers',
    ];

    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropForeign(['organisation_id']);
        });

        foreach ($this->ownedTables as $ownedTable) {
            Schema::table($ownedTable, function (Blueprint $table): void {
                $table->unsignedBigInteger('organisation_id')->nullable(false)->change();
            });
        }

        Schema::table('events', function (Blueprint $table): void {
            $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropForeign(['organisation_id']);
        });

        foreach ($this->ownedTables as $ownedTable) {
            Schema::table($ownedTable, function (Blueprint $table): void {
                $table->unsignedBigInteger('organisation_id')->nullable()->change();
            });
        }

        Schema::table('events', function (Blueprint $table): void {
            $table->foreign('organisation_id')->references('id')->on('organisations')->nullOnDelete();
        });
    }
};

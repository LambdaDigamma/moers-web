<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every content table an owning organisation, and posts, events and pages the user who
 * created them (for "authors edit their own drafts"). The owner columns start nullable; the
 * backfill fills them and the next migration makes them required. An organisation that still
 * owns content cannot be deleted.
 *
 * Child rows (page blocks, ticket options, parking occupancies, waste schedule items) belong to
 * the organisation of their parent and get no column. Events have had organisation_id from the
 * start; the last ownership migration tightens it.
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
        'tickets',
        'livestream_schedules',
        'radio_broadcasts',
        'parking_areas',
        'rubbish_streets',
        'trackers',
    ];

    /**
     * @var list<string>
     */
    private array $authoredTables = ['posts', 'events', 'mm_pages'];

    public function up(): void
    {
        foreach ($this->ownedTables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->foreignId('organisation_id')->nullable()->index()->constrained('organisations')->restrictOnDelete();
            });
        }

        foreach ($this->authoredTables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->authoredTables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropConstrainedForeignId('created_by');
            });
        }

        foreach ($this->ownedTables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropConstrainedForeignId('organisation_id');
            });
        }
    }
};

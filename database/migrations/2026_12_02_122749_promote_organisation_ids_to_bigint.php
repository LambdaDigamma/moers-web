<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promotes organisations.id from `increments` (integer) to bigint, and with it every column
 * that references it, so all organisation_id columns have the type of events.organisation_id
 * and of the ownership columns that follow. The foreign keys are dropped for the change and
 * added again with their previous actions.
 */
return new class extends Migration
{
    /**
     * The columns that reference organisations.id, with their nullability and the actions of
     * their foreign keys.
     *
     * @var array<string, array{nullable: bool, on_update: ?string, on_delete: string}>
     */
    private array $references = [
        'organisation_user' => ['nullable' => false, 'on_update' => 'cascade', 'on_delete' => 'cascade'],
        'groups' => ['nullable' => true, 'on_update' => 'cascade', 'on_delete' => 'set null'],
        'events' => ['nullable' => true, 'on_update' => null, 'on_delete' => 'set null'],
        'organisation_invitations' => ['nullable' => false, 'on_update' => 'cascade', 'on_delete' => 'cascade'],
    ];

    public function up(): void
    {
        $this->dropForeignKeys();

        DB::statement('ALTER TABLE organisations ALTER COLUMN id TYPE bigint');
        DB::statement('ALTER SEQUENCE organisations_id_seq AS bigint');

        foreach ($this->references as $table => $reference) {
            if ($table === 'events') {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($reference): void {
                $blueprint->unsignedBigInteger('organisation_id')->nullable($reference['nullable'])->change();
            });
        }

        $this->addForeignKeys();
    }

    public function down(): void
    {
        $this->dropForeignKeys();

        foreach ($this->references as $table => $reference) {
            if ($table === 'events') {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($reference): void {
                $blueprint->unsignedInteger('organisation_id')->nullable($reference['nullable'])->change();
            });
        }

        DB::statement('ALTER SEQUENCE organisations_id_seq AS integer');
        DB::statement('ALTER TABLE organisations ALTER COLUMN id TYPE integer');

        $this->addForeignKeys();
    }

    private function dropForeignKeys(): void
    {
        foreach (array_keys($this->references) as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropForeign(['organisation_id']);
            });
        }
    }

    private function addForeignKeys(): void
    {
        foreach ($this->references as $table => $reference) {
            Schema::table($table, function (Blueprint $blueprint) use ($reference): void {
                $foreign = $blueprint->foreign('organisation_id')->references('id')->on('organisations');

                if ($reference['on_update'] !== null) {
                    $foreign->onUpdate($reference['on_update']);
                }

                $foreign->onDelete($reference['on_delete']);
            });
        }
    }
};

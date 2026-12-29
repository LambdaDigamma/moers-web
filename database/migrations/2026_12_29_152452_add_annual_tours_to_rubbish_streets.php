<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rubbish_streets', function (Blueprint $table): void {
            $table->json('annual_tours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rubbish_streets', function (Blueprint $table): void {
            $table->dropColumn('annual_tours');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The news tab is a page now (2026_12_06_140001 converted the sections), so the section
     * tables go.
     */
    public function up(): void
    {
        Schema::dropIfExists('news_section_feed');
        Schema::dropIfExists('news_sections');
    }

    /**
     * Brings back the empty tables; the sections themselves live on in the News page.
     */
    public function down(): void
    {
        (require database_path('migrations/2026_12_02_190000_create_news_sections_tables.php'))->up();
    }
};

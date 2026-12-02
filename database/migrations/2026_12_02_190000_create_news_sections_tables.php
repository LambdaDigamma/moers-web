<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The sections of an organisation's news tab, edited in the CMS. Each shows the posts of
     * its feeds; `key` is the id the apps receive for the section.
     */
    public function up(): void
    {
        Schema::create('news_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('key');
            $table->json('title')->nullable();
            $table->boolean('show_title')->default(true);
            $table->string('layout');
            $table->unsignedSmallInteger('item_limit');
            $table->boolean('manual_order')->default(false);
            $table->string('link_title')->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'key']);
            $table->index(['organisation_id', 'position']);
        });

        Schema::create('news_section_feed', function (Blueprint $table) {
            $table->foreignId('news_section_id')->constrained('news_sections')->cascadeOnDelete();
            $table->foreignId('feed_id')->constrained('feeds')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);

            $table->primary(['news_section_id', 'feed_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_section_feed');
        Schema::dropIfExists('news_sections');
    }
};

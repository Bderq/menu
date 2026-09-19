<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Poster content lives in poster_slides since 2026_09_19_060200; these
     * columns are the pre-slides single-poster fields.
     */
    public function up(): void
    {
        Schema::table('posters', function (Blueprint $table) {
            $table->dropColumn(['subtitle', 'body', 'image_path', 'badge_text', 'cta_text', 'cta_url']);
        });
    }

    /** Restores the (empty) columns only — the dropped values are not recoverable here. */
    public function down(): void
    {
        Schema::table('posters', function (Blueprint $table) {
            $table->string('subtitle')->nullable();
            $table->text('body')->nullable();
            $table->string('image_path')->nullable();
            $table->string('badge_text')->nullable();
            $table->string('cta_text')->nullable();
            $table->string('cta_url')->nullable();
        });
    }
};

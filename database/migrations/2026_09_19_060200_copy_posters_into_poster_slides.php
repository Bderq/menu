<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Idempotent: posters that already have a slide are skipped. The legacy
     * columns on `posters` are intentionally left in place for one release.
     */
    public function up(): void
    {
        DB::table('posters')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('poster_slides')
                ->whereColumn('poster_slides.poster_id', 'posters.id'))
            ->orderBy('id')
            ->each(function ($poster) {
                $body = trim(implode("\n", array_filter([$poster->subtitle, $poster->body])));

                DB::table('poster_slides')->insert([
                    'poster_id' => $poster->id,
                    'sort' => 0,
                    'title' => $poster->title,
                    'badge_text' => $poster->badge_text,
                    'body' => $body !== '' ? $body : null,
                    'image_path' => $poster->image_path,
                    'cta_text' => $poster->cta_text,
                    'cta_url' => $poster->cta_url,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        // Slides are dropped with the poster_slides table.
    }
};

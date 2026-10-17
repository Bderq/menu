<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('song_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visitor_id')->constrained()->cascadeOnDelete();
            // "isrc:XXXXXXXXXXXX" when Spotify gives one (album/single/remaster
            // releases of the same recording collapse into one key), else "spotify:<track id>".
            $table->string('track_key', 64);
            $table->string('track_name');
            $table->string('artist');
            $table->smallInteger('vote'); // 1 = like, -1 = dislike
            $table->timestamps();

            // One opinion per visitor per song per venue; changing it updates the row.
            $table->unique(['store_id', 'visitor_id', 'track_key']);
            $table->index(['store_id', 'track_key']);
            $table->index(['store_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('song_votes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dart_throws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dart_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dart_player_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('turn_no');
            $table->smallInteger('dart_no');
            $table->smallInteger('segment');    // 0 miss, 1-20, 25 bull
            $table->smallInteger('multiplier'); // 1-3
            $table->timestamp('created_at')->nullable();

            // Score, bust and checkout are never stored: they are replayed from these rows.
            $table->unique(['dart_match_id', 'turn_no', 'dart_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dart_throws');
    }
};

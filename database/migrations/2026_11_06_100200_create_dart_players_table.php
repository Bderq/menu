<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dart_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dart_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visitor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 20);
            $table->smallInteger('seat_order');
            $table->boolean('is_host')->default(false);
            $table->timestamp('left_at')->nullable();
            $table->string('result')->nullable(); // won | lost | withdrew, written at the end
            // End-of-match snapshot from DartEngine, so profiles never replay throws.
            $table->unsignedSmallInteger('darts_thrown')->default(0);
            $table->unsignedInteger('points_scored')->default(0);
            $table->unsignedSmallInteger('doubles')->default(0);
            $table->unsignedSmallInteger('triples')->default(0);
            $table->unsignedSmallInteger('bulls')->default(0);
            $table->unsignedSmallInteger('misses')->default(0);
            $table->unsignedSmallInteger('tons')->default(0);
            $table->unsignedSmallInteger('max_turn')->default(0);
            $table->unsignedSmallInteger('max_checkout')->default(0);
            $table->unsignedSmallInteger('c180')->default(0);
            $table->timestamps();

            $table->unique(['dart_match_id', 'visitor_id']);
            $table->unique(['dart_match_id', 'member_id']);
            $table->index('member_id');
        });

        Schema::table('dart_matches', function (Blueprint $table) {
            $table->foreign('winner_player_id')->references('id')->on('dart_players')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dart_matches', function (Blueprint $table) {
            $table->dropForeign(['winner_player_id']);
        });

        Schema::dropIfExists('dart_players');
    }
};

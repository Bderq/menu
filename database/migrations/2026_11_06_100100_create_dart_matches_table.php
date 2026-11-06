<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dart_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('code', 4);
            $table->string('status')->default('lobby'); // lobby | playing | finished | abandoned | cancelled
            $table->string('end_reason')->nullable();   // checkout | host_ended | stale | all_left
            $table->smallInteger('mode')->default(501);
            $table->boolean('double_out')->default(true);
            $table->smallInteger('player_count')->nullable();
            // FK to dart_players is added after that table exists (circular reference).
            $table->unsignedBigInteger('winner_player_id')->nullable();
            $table->boolean('counts_for_stats')->default(false);
            $table->timestamp('voided_at')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
            $table->index('counts_for_stats');
        });

        // A room code is unique among a branch's open rooms only; finished ones free it up.
        DB::statement("CREATE UNIQUE INDEX dart_matches_open_code_unique ON dart_matches (store_id, code) WHERE status IN ('lobby', 'playing')");
    }

    public function down(): void
    {
        Schema::dropIfExists('dart_matches');
    }
};

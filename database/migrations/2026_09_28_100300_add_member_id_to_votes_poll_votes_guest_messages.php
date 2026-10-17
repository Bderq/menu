<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One like / one poll vote per member, across all of their devices.
        // Pre-membership rows keep member_id NULL, which unique indexes ignore.
        Schema::table('votes', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['member_id', 'product_id']);
        });

        Schema::table('poll_votes', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['poll_id', 'member_id']);
        });

        Schema::table('guest_messages', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            // Written but never forwarded to Telegram (the sender is banned).
            $table->boolean('is_suppressed')->default(false);
        });

        // "Bu şarkıyı ___ istedi": looked up on every 10s now-playing poll.
        Schema::table('song_requests', function (Blueprint $table) {
            $table->index(['store_id', 'chosen_track_uri']);
        });
    }

    public function down(): void
    {
        Schema::table('song_requests', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'chosen_track_uri']);
        });

        Schema::table('guest_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('member_id');
            $table->dropColumn('is_suppressed');
        });

        Schema::table('poll_votes', function (Blueprint $table) {
            $table->dropUnique(['poll_id', 'member_id']);
            $table->dropConstrainedForeignId('member_id');
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->dropUnique(['member_id', 'product_id']);
            $table->dropConstrainedForeignId('member_id');
        });
    }
};

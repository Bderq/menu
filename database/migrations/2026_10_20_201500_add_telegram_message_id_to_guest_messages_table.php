<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Latest Telegram notification for this message, so a ".r" reply to it can be mapped back.
        Schema::table('guest_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('telegram_message_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('guest_messages', function (Blueprint $table) {
            $table->dropColumn('telegram_message_id');
        });
    }
};

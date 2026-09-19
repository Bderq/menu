<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Recurring weekly window: ISO weekdays (1=Mon..7=Sun) + a daily time range, all nullable. */
    public function up(): void
    {
        Schema::table('posters', function (Blueprint $table) {
            $table->json('schedule_days')->nullable()->after('ends_at');
            $table->time('schedule_from')->nullable()->after('schedule_days');
            $table->time('schedule_to')->nullable()->after('schedule_from');
        });
    }

    public function down(): void
    {
        Schema::table('posters', function (Blueprint $table) {
            $table->dropColumn(['schedule_days', 'schedule_from', 'schedule_to']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_items', function (Blueprint $table) {
            $table->unsignedInteger('sort')->default(0)->after('is_optional');
        });

        // Existing rows keep their current (id) order instead of all collapsing to 0.
        DB::statement(<<<'SQL'
            UPDATE campaign_items
            SET sort = ranked.rn - 1
            FROM (
                SELECT id, row_number() OVER (PARTITION BY campaign_id ORDER BY id) AS rn
                FROM campaign_items
            ) ranked
            WHERE campaign_items.id = ranked.id
        SQL);

        Schema::table('campaign_items', function (Blueprint $table) {
            $table->index(['campaign_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::table('campaign_items', function (Blueprint $table) {
            $table->dropIndex(['campaign_id', 'sort']);
            $table->dropColumn('sort');
        });
    }
};

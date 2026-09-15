<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('guest_messages', function (Blueprint $table) {
            $table->foreignId('visit_id')->nullable()->after('store_id')->constrained()->nullOnDelete();
            $table->foreignId('table_id')->nullable()->after('visit_id')->constrained('store_tables')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guest_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('visit_id');
            $table->dropConstrainedForeignId('table_id');
        });
    }
};

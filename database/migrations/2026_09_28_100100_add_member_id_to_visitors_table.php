<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Logging in = pointing this device's visitor at a member; logging out = clearing it.
        Schema::table('visitors', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->after('uuid')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('member_id');
        });
    }
};

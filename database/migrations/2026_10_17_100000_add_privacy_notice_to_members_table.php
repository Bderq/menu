<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Proof of the KVKK md. 10 notice: when the member ticked "Aydınlatma Metni'ni okudum",
        // and which version of the text that was. An acknowledgement, not consent.
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('privacy_notice_at')->nullable();
            $table->string('privacy_notice_version', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['privacy_notice_at', 'privacy_notice_version']);
        });
    }
};

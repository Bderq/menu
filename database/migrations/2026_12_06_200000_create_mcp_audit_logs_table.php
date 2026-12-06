<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_id')->index();
            // Kullanıcı silinse bile log kalsın: FK yok.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('tool');
            $table->string('action', 16); // preview | apply | revert
            $table->json('arguments')->nullable();
            // Satır başına {model, id, field, before, after, ...}
            $table->json('changes')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_audit_logs');
    }
};

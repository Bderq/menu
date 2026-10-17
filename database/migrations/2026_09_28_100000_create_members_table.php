<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            // Google's stable account id. Null for phone members (later phase).
            $table->string('google_sub')->nullable()->unique();
            // Admin-only. Never sent to the menu frontend.
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable()->unique();
            // Public identity. Null until the member picks one right after the first login.
            $table->string('nickname', 40)->nullable();
            // Normalized form (Turkish lower-case, collapsed spaces) that uniqueness is checked on.
            $table->string('nickname_key', 80)->nullable()->unique();
            $table->timestamp('nickname_changed_at')->nullable();
            // Silent ban: the member keeps using the app, their actions just go nowhere.
            $table->timestamp('banned_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};

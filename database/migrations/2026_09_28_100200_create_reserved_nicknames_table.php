<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nicknames the staff already use for regulars, held back so a stranger can't take them.
        Schema::create('reserved_nicknames', function (Blueprint $table) {
            $table->id();
            $table->string('nickname', 40);
            $table->string('nickname_key', 80)->unique();
            $table->string('note')->nullable();
            // Set once the regular signs up and the nickname is handed to them.
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reserved_nicknames');
    }
};

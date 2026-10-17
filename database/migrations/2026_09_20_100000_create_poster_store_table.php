<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Posters ↔ stores. A poster with no rows here shows in every store (the
     * behaviour before this table existed), so existing posters are unaffected.
     */
    public function up(): void
    {
        Schema::create('poster_store', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poster_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['poster_id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poster_store');
    }
};

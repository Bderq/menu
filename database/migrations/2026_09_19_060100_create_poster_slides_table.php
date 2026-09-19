<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poster_slides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poster_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('title');
            $table->string('badge_text')->nullable();
            $table->text('body')->nullable();
            $table->string('caption', 60)->nullable();
            $table->string('image_path')->nullable();
            $table->string('cta_text')->nullable();
            $table->string('cta_url')->nullable();
            $table->timestamps();

            $table->index(['poster_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poster_slides');
    }
};

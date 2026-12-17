<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_review_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->constrained('synthetic_verifications');
            $table->string('position', 16);
            $table->string('storage_key');
            $table->timestamps();
            $table->unique(['verification_id', 'position']);
        });
        Schema::create('synthetic_image_access_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->constrained('synthetic_verifications');
            $table->foreignId('reviewer_id')->constrained('users');
            $table->string('position', 16);
            $table->timestamp('accessed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_image_access_events');
        Schema::dropIfExists('synthetic_review_images');
    }
};

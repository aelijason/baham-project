<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_verification_prototypes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->string('method', 16);
            $table->string('status', 16);
            $table->timestamps();
        });
        Schema::create('image_verification_prototype_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->constrained('image_verification_prototypes');
            $table->string('position', 16);
            $table->string('storage_key');
            $table->timestamps();
            $table->unique(['verification_id', 'position']);
        });
        Schema::create('image_verification_prototype_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->constrained('image_verification_prototypes');
            $table->foreignId('actor_id')->constrained('users');
            $table->string('action', 24);
            $table->string('position', 16)->nullable();
            $table->timestamp('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_verification_prototype_events');
        Schema::dropIfExists('image_verification_prototype_files');
        Schema::dropIfExists('image_verification_prototypes');
    }
};

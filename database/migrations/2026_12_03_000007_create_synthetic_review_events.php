<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->constrained('synthetic_verifications');
            $table->foreignId('reviewer_id')->constrained('users');
            $table->string('decision', 16);
            $table->timestamp('occurred_at');
            $table->index(['verification_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_review_events');
    }
};

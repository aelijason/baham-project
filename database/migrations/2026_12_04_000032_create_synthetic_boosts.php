<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_boosts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_entry_id')->unique()->constrained('synthetic_credit_entries')->cascadeOnDelete();
            $table->uuid('fixture_key');
            $table->unsignedInteger('fixture_cost');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->unique(['user_id', 'fixture_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_boosts');
    }
};

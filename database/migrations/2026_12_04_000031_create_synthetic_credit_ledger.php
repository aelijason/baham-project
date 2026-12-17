<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('delta');
            $table->uuid('fixture_key');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'fixture_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_credit_entries');
    }
};

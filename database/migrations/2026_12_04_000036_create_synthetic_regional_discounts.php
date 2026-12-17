<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_regional_discounts', function (Blueprint $table) {
            $table->string('region', 16)->primary();
            $table->string('kind', 10);
            $table->unsignedBigInteger('value');
            $table->string('currency', 3);
            $table->boolean('enabled')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
        Schema::create('synthetic_regional_discount_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('region', 16);
            $table->string('kind', 10);
            $table->unsignedBigInteger('value');
            $table->string('currency', 3);
            $table->boolean('enabled');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_regional_discount_events');
        Schema::dropIfExists('synthetic_regional_discounts');
    }
};

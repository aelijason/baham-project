<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_regional_prices', function (Blueprint $table) {
            $table->string('region', 16)->primary();
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });
        Schema::create('synthetic_regional_price_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('region', 16);
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_regional_price_events');
        Schema::dropIfExists('synthetic_regional_prices');
    }
};

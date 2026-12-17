<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_payment_methods', function (Blueprint $table) {
            $table->string('method', 20)->primary();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
        Schema::create('synthetic_payment_method_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('method', 20);
            $table->boolean('enabled');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_payment_method_events');
        Schema::dropIfExists('synthetic_payment_methods');
    }
};

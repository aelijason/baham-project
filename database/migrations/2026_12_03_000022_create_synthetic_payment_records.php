<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_payment_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('match_id')->constrained('synthetic_matches')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->uuid('idempotency_key');
            $table->string('fixture_state', 32);
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
        });
        Schema::create('synthetic_payment_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('synthetic_payment_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('fixture_state', 32);
            $table->timestamps();
        });
        Schema::create('synthetic_refund_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('synthetic_payment_records')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('fixture_state', 32);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_refund_records');
        Schema::dropIfExists('synthetic_payment_records');
        Schema::dropIfExists('synthetic_payment_orders');
    }
};

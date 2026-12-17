<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_bank_transfer_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('synthetic_payment_orders')->cascadeOnDelete();
            $table->uuid('reference')->unique();
            $table->timestamp('created_at');
        });
        Schema::create('synthetic_bank_transfer_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reference_id')->constrained('synthetic_bank_transfer_references')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 24);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_bank_transfer_reviews');
        Schema::dropIfExists('synthetic_bank_transfer_references');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive: one immutable receipt per successful manual-payment order. The snapshot keeps the details
// shown on the receipt as they were when the payment was approved.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('receipt_number', 32)->unique();
            $table->foreignId('payment_order_id')->unique()->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('payment_submission_id')->constrained('payment_submissions')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('snapshot');
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->index(['user_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_receipts');
    }
};

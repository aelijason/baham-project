<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_bank_preview_orders', function (Blueprint $table) {
            $table->foreignId('match_id')->primary()->constrained('synthetic_matches')->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained('synthetic_payment_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_bank_preview_orders');
    }
};

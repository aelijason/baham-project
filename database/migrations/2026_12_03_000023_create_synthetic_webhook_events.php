<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('synthetic_payment_records', function (Blueprint $table) {
            $table->unique('order_id');
        });
        Schema::create('synthetic_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_key')->unique();
            $table->foreignId('order_id')->constrained('synthetic_payment_orders')->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_webhook_events');
        Schema::table('synthetic_payment_records', function (Blueprint $table) {
            $table->dropUnique(['order_id']);
        });
    }
};

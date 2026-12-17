<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('agent_fixture', 16);
            $table->unsignedBigInteger('amount');
            $table->uuid('request_key')->unique();
            $table->string('state', 16);
            $table->string('test_marker')->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('synthetic_withdrawal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('withdrawal_id')->constrained('synthetic_withdrawals')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('state', 16);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_withdrawal_events');
        Schema::dropIfExists('synthetic_withdrawals');
    }
};

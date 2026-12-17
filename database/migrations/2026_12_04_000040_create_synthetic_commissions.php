<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_commissions', function (Blueprint $table) {
            $table->id();
            $table->string('client_fixture', 16);
            $table->string('agent_fixture', 16);
            $table->string('milestone_fixture', 16);
            $table->unsignedBigInteger('amount');
            $table->string('state', 16);
            $table->timestamps();
            $table->unique(['client_fixture', 'milestone_fixture']);
        });
        Schema::create('synthetic_commission_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commission_id')->constrained('synthetic_commissions')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('state', 16);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_commission_events');
        Schema::dropIfExists('synthetic_commissions');
    }
};

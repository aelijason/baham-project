<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_agent_change_requests', function (Blueprint $table) {
            $table->string('client_fixture', 16)->primary();
            $table->string('agent_fixture', 16);
            $table->timestamp('created_at');
        });
        Schema::create('synthetic_agent_change_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('client_fixture', 16);
            $table->string('agent_fixture', 16);
            $table->string('action', 16);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_agent_change_events');
        Schema::dropIfExists('synthetic_agent_change_requests');
    }
};

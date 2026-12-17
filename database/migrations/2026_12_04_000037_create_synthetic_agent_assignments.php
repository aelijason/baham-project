<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_assisted_agents', function (Blueprint $table) {
            $table->string('fixture', 16)->primary();
            $table->boolean('approved')->default(false);
            $table->timestamps();
        });
        Schema::create('synthetic_assisted_assignments', function (Blueprint $table) {
            $table->string('client_fixture', 16)->primary();
            $table->string('agent_fixture', 16);
            $table->string('package_fixture', 16);
            $table->timestamps();
        });
        Schema::create('synthetic_assisted_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->string('agent_fixture', 16);
            $table->string('client_fixture', 16)->nullable();
            $table->string('package_fixture', 16)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_assisted_events');
        Schema::dropIfExists('synthetic_assisted_assignments');
        Schema::dropIfExists('synthetic_assisted_agents');
    }
};

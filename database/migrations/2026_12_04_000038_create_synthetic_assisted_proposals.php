<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_assisted_candidate_consents', function (Blueprint $table) {
            $table->id();
            $table->string('client_fixture', 16);
            $table->string('candidate_fixture', 16);
            $table->boolean('allowed')->default(false);
            $table->unique(['client_fixture', 'candidate_fixture']);
        });
        Schema::create('synthetic_assisted_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('client_fixture', 16);
            $table->string('agent_fixture', 16);
            $table->string('candidate_fixture', 16);
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['client_fixture', 'candidate_fixture']);
        });
        Schema::create('synthetic_assisted_proposal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('client_fixture', 16);
            $table->string('candidate_fixture', 16);
            $table->string('action', 24);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_assisted_proposal_events');
        Schema::dropIfExists('synthetic_assisted_proposals');
        Schema::dropIfExists('synthetic_assisted_candidate_consents');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_match_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->string('status', 16);
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->unique(['user_id', 'fixture_id']);
        });
        Schema::create('synthetic_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->foreignId('request_id')->unique()->constrained('synthetic_match_requests')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'fixture_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_matches');
        Schema::dropIfExists('synthetic_match_requests');
    }
};

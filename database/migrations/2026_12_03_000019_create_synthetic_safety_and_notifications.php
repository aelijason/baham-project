<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_account_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'fixture_id']);
        });
        Schema::create('synthetic_fixture_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->string('reason', 24);
            $table->timestamp('created_at');
        });
        Schema::create('synthetic_request_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_id')->constrained('synthetic_match_requests')->cascadeOnDelete();
            $table->string('event', 24);
            $table->timestamp('created_at');
            $table->unique(['request_id', 'event']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_request_notifications');
        Schema::dropIfExists('synthetic_fixture_reports');
        Schema::dropIfExists('synthetic_account_blocks');
    }
};

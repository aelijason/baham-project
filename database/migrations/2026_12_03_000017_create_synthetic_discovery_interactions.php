<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_discovery_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'fixture_id']);
        });
        Schema::create('synthetic_discovery_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->index(['fixture_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_discovery_views');
        Schema::dropIfExists('synthetic_discovery_likes');
    }
};

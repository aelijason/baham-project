<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_fixtures', function (Blueprint $table) {
            $table->id();
            $table->string('display_name');
            $table->unsignedSmallInteger('age');
            $table->string('gender');
            $table->string('preferred_gender');
            $table->unsignedSmallInteger('age_min');
            $table->unsignedSmallInteger('age_max');
            $table->boolean('visible')->default(false);
            $table->boolean('approved_fixture')->default(false);
            $table->boolean('active')->default(false);
            $table->timestamps();
        });

        Schema::create('discovery_fixture_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('discovery_fixtures')->cascadeOnDelete();
            $table->unique(['blocker_id', 'blocked_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_fixture_blocks');
        Schema::dropIfExists('discovery_fixtures');
    }
};

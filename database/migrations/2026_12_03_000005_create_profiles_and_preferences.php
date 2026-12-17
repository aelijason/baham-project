<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            foreach (['display_name', 'gender', 'country', 'city', 'marital_status', 'education', 'occupation', 'languages'] as $field) {
                $table->string($field, 120)->nullable();
            }
            $table->text('bio')->nullable();
            $table->boolean('visible')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->unsignedSmallInteger('age_min')->nullable();
            $table->unsignedSmallInteger('age_max')->nullable();
            foreach (['gender', 'locations', 'education', 'marital_status', 'languages'] as $field) {
                $table->string($field, 255)->nullable();
            }
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preferences');
        Schema::dropIfExists('profiles');
    }
};

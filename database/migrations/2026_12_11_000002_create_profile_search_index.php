<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_search_index', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('age');
            $table->date('age_as_of');
            $table->string('gender', 12)->nullable();
            $table->unsignedTinyInteger('height')->nullable();
            $table->string('marital_status', 120)->nullable();
            $table->string('country', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('education', 120)->nullable();
            $table->string('profession', 120)->nullable();
            $table->string('employment_status', 120)->nullable();
            $table->string('religion', 120)->nullable();
            $table->string('sect', 120)->nullable();
            $table->timestamps();
            $table->index(['age_as_of', 'gender', 'age']);
            $table->index(['country', 'city']);
            $table->index(['religion', 'sect']);
            $table->index(['education', 'profession']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_search_index');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_profile_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('profile_owner_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('visited_at');
            $table->index(['profile_owner_id', 'visited_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_profile_visits');
    }
};

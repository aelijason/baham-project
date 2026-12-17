<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_chat_payment_fixtures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->unique()->constrained('synthetic_matches')->cascadeOnDelete();
            $table->boolean('test_viewer_confirmed')->default(false);
            $table->boolean('test_example_confirmed')->default(false);
        });
        Schema::create('synthetic_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('synthetic_matches')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->string('body', 1000);
            $table->timestamp('created_at');
            $table->index(['match_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_chat_messages');
        Schema::dropIfExists('synthetic_chat_payment_fixtures');
    }
};

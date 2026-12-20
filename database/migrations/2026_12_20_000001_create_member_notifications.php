<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 64);
            $table->string('category', 40);
            $table->string('priority', 12)->default('normal');
            $table->string('source_type', 40)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('dedupe_key', 160);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['recipient_id', 'dedupe_key']);
            $table->index(['recipient_id', 'dismissed_at', 'archived_at', 'created_at']);
            $table->index(['recipient_id', 'read_at']);
            $table->index(['recipient_id', 'category', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notifications');
    }
};

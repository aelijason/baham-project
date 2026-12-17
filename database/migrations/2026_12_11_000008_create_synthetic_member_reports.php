<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_member_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 32);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->index(['reporter_id', 'target_id', 'status']);
            $table->index(['status', 'created_at']);
        });
        Schema::create('synthetic_member_report_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->constrained('synthetic_member_reports')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['report_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_member_report_events');
        Schema::dropIfExists('synthetic_member_reports');
    }
};

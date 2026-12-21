<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_security_deliveries', function (Blueprint $table): void {
            $table->text('recipient')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedSmallInteger('cycle_attempt_count')->default(0);
            $table->string('failure_kind', 32)->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->unsignedBigInteger('queue_job_id')->nullable();
        });
        Schema::create('admin_security_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('notification_id');
            $table->unsignedInteger('attempt_number');
            $table->string('outcome', 20);
            $table->string('failure_kind', 32)->nullable();
            $table->timestamp('occurred_at');
            $table->unique(['notification_id', 'attempt_number'], 'admin_security_attempt_unique');
            $table->foreign('notification_id')->references('id')->on('notifications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_security_delivery_attempts');
        Schema::table('admin_security_deliveries', function (Blueprint $table): void {
            $table->dropColumn(['recipient', 'attempt_count', 'cycle_attempt_count', 'failure_kind', 'processing_started_at', 'queue_job_id']);
        });
    }
};

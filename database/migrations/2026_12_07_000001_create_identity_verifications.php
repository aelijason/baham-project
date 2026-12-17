<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('identity_verified_at')->nullable()->index();
        });
        Schema::create('identity_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('method', 16);
            $table->string('status', 16)->index();
            $table->timestamp('consented_at');
            $table->string('consent_version', 32);
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('identity_verification_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_id')->constrained('identity_verifications')->cascadeOnDelete();
            $table->string('position', 16);
            $table->string('storage_key', 255);
            $table->timestamps();
            $table->unique(['verification_id', 'position']);
        });
        Schema::create('identity_verification_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_id')->constrained('identity_verifications')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->string('position', 16)->nullable();
            $table->timestamp('occurred_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verification_events');
        Schema::dropIfExists('identity_verification_files');
        Schema::dropIfExists('identity_verifications');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('identity_verified_at'));
    }
};

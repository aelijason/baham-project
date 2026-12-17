<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_publication_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('version', 40)->nullable();
            $table->timestamps();
        });
        Schema::table('member_profile_photos', function (Blueprint $table): void {
            $table->text('review_reason')->nullable();
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });
        Schema::create('profile_photo_review_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('photo_id')->nullable();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->text('private_notes')->nullable();
            $table->timestamp('created_at');
        });
        Schema::table('profiles', function (Blueprint $table): void {
            $table->timestamp('discovery_blocked_at')->nullable();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
        Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn('discovery_blocked_at'));
        Schema::dropIfExists('profile_photo_review_events');
        Schema::table('member_profile_photos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_reason', 'review_notes', 'reviewed_at']);
        });
        Schema::dropIfExists('profile_publication_consents');
    }
};

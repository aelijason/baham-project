<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->json('requested_positions')->nullable();
            $table->unsignedInteger('submission_version')->default(1);
        });
        Schema::table('identity_verification_events', function (Blueprint $table): void {
            $table->json('details')->nullable();
            $table->unsignedInteger('submission_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('identity_verification_events', function (Blueprint $table): void {
            $table->dropColumn(['details', 'submission_version']);
        });
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->dropColumn(['requested_positions', 'submission_version']);
        });
    }
};

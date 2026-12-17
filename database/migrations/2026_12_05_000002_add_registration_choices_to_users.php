<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('profile_created_for', 16)->default('myself');
            $table->text('candidate_role')->nullable();
            $table->timestamp('registration_notices_acknowledged_at')->nullable();
            $table->string('registration_notice_version', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['profile_created_for', 'candidate_role', 'registration_notices_acknowledged_at', 'registration_notice_version']);
        });
    }
};

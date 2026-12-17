<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('member_deactivated_at')->nullable();
            $table->string('member_security_version', 40)->nullable();
        });
        Schema::create('member_security_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('secret')->nullable();
            $table->text('pending_secret')->nullable();
            $table->timestamp('pending_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('last_counter')->nullable();
            $table->text('recovery_hashes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_security_settings');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['member_deactivated_at', 'member_security_version']));
    }
};

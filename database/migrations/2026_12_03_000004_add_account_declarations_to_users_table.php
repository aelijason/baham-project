<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('birth_date')->nullable(); // Encrypted by the model; never exposed.
            $table->timestamp('adult_declared_at')->nullable();
            $table->timestamp('preview_consent_at')->nullable(); // Not acceptance of final legal terms.
            $table->enum('locale', ['en', 'ur'])->default('en');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['birth_date', 'adult_declared_at', 'preview_consent_at', 'locale']);
        });
    }
};

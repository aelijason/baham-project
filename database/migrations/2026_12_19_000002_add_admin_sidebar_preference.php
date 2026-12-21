<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_display_preferences', function (Blueprint $table): void {
            $table->boolean('sidebar_collapsed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('admin_display_preferences', function (Blueprint $table): void {
            $table->dropColumn('sidebar_collapsed');
        });
    }
};

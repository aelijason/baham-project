<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_search_index', function (Blueprint $table): void {
            $table->json('ethnicity')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profile_search_index', function (Blueprint $table): void {
            $table->dropColumn('ethnicity');
        });
    }
};

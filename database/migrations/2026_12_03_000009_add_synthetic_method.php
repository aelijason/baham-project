<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('synthetic_verifications', function (Blueprint $table) {
            $table->string('method', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('synthetic_verifications', function (Blueprint $table) {
            $table->dropColumn('method');
        });
    }
};

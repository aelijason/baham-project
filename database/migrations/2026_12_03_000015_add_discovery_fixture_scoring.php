<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_fixtures', function (Blueprint $table) {
            foreach (['location', 'education', 'marital_status', 'language'] as $factor) {
                $table->string($factor)->nullable();
                $table->string('preferred_'.$factor)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('discovery_fixtures', function (Blueprint $table) {
            foreach (['location', 'education', 'marital_status', 'language'] as $factor) {
                $table->dropColumn([$factor, 'preferred_'.$factor]);
            }
        });
    }
};

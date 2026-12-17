<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_disclosure_consents', function (Blueprint $table) {
            $table->foreignId('match_id')->primary()->constrained('synthetic_matches')->cascadeOnDelete();
            $table->boolean('viewer_contact')->default(false);
            $table->boolean('example_contact')->default(false);
            $table->boolean('viewer_photo')->default(false);
            $table->boolean('example_photo')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_disclosure_consents');
    }
};

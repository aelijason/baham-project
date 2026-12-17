<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_payment_simulations', function (Blueprint $table) {
            $table->foreignId('match_id')->primary()->constrained('synthetic_matches')->cascadeOnDelete();
            $table->boolean('viewer_simulated')->default(false);
            $table->boolean('example_simulated')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_payment_simulations');
    }
};

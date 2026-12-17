<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_regional_order_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('region', 16);
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->uuid('fixture_key');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'fixture_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synthetic_regional_order_snapshots');
    }
};

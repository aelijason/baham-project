<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive manual-payment schema. Financial records keep their rows when an account is deleted
// (member references become null); retention and anonymisation policy is still an owner decision.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('method', 20);
            $table->string('account_title', 120);
            $table->string('account_number', 64);
            $table->string('iban', 34)->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'method']);
        });

        Schema::create('payment_account_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->json('changes')->nullable();
            $table->timestamp('occurred_at')->index();
        });

        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('service', 30);
            $table->string('plan_code', 30);
            $table->unsignedSmallInteger('duration_months');
            $table->json('price_snapshot');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('status', 20);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->string('method', 20);
            $table->foreignId('payment_account_id')->nullable()->constrained('payment_accounts')->nullOnDelete();
            $table->json('account_snapshot');
            $table->string('transaction_id', 64);
            $table->text('sender')->nullable();
            $table->string('proof_key', 160);
            $table->string('proof_type', 10);
            $table->unsignedInteger('proof_bytes');
            $table->string('status', 20);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['payment_order_id', 'attempt']);
            $table->index(['status', 'submitted_at']);
            $table->index(['method', 'transaction_id']);
        });

        // A transaction ID may be used once per method; reuse is only possible on the order that claimed it.
        Schema::create('payment_transaction_claims', function (Blueprint $table): void {
            $table->id();
            $table->string('method', 20);
            $table->string('normalized_transaction_id', 64);
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->timestamp('created_at');
            // Explicit name: the generated one is 67 characters, over MySQL's 64-character identifier limit.
            $table->unique(['method', 'normalized_transaction_id'], 'payment_txn_claims_method_txn_unique');
        });

        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('payment_submission_id')->nullable()->constrained('payment_submissions')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->json('details')->nullable();
            $table->timestamp('occurred_at')->index();
        });

        Schema::create('member_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('payment_order_id')->unique()->constrained('payment_orders')->restrictOnDelete();
            $table->string('plan_code', 30);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();
            $table->index(['user_id', 'ends_at']);
        });

        Schema::create('admin_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('event', 64);
            $table->string('source_type', 40);
            $table->string('source_id', 64);
            $table->string('dedupe_key', 160);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['recipient_id', 'dedupe_key']);
            $table->index(['recipient_id', 'read_at', 'created_at']);
        });

        // Email outbox: one row per intended message, so retries and duplicate dispatches send at most once.
        Schema::create('payment_mail_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('dedupe_key', 160)->unique();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_email', 254)->nullable();
            $table->string('template', 40);
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->string('status', 12)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_mail_outbox');
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('member_subscriptions');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payment_transaction_claims');
        Schema::dropIfExists('payment_submissions');
        Schema::dropIfExists('payment_orders');
        Schema::dropIfExists('payment_account_events');
        Schema::dropIfExists('payment_accounts');
    }
};

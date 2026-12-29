<?php

namespace App\Modules\Billing;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Proof submission never activates a service; it only places the order under administrator review. */
final class SubmissionService
{
    public function __construct(private readonly ProofStorage $proofs, private readonly OrderService $orders) {}

    /** @param array{payment_account_id: int, transaction_id: string, sender?: ?string} $data */
    public function submit(User $user, string $reference, array $data, UploadedFile $proof): object
    {
        $this->orders->expireStale($user->id);
        $order = DB::table('payment_orders')->where('reference', $reference)->where('user_id', $user->id)->first();
        abort_if(! $order, 404);
        $this->assertSubmittable($order);
        $stored = $this->proofs->store($proof, $order->id);
        $alerts = app(PaymentAlerts::class);
        try {
            $submissionId = DB::transaction(function () use ($user, $order, $data, $stored, $alerts): int {
                $locked = DB::table('payment_orders')->where('id', $order->id)->where('user_id', $user->id)->lockForUpdate()->first();
                $this->assertSubmittable($locked);
                // A listed Baham account is chosen when one exists; otherwise the member names the method they paid with.
                $account = null;
                if (! empty($data['payment_account_id'])) {
                    $account = DB::table('payment_accounts')->where('id', $data['payment_account_id'])->where('is_active', true)->first();
                    if (! $account) {
                        throw ValidationException::withMessages(['payment_account_id' => __('member_payments.account_unavailable')]);
                    }
                } elseif (DB::table('payment_accounts')->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['payment_account_id' => __('member_payments.account_unavailable')]);
                }
                $method = $account->method ?? (string) ($data['method'] ?? '');
                if (! in_array($method, (array) config('payments.methods'), true)) {
                    throw ValidationException::withMessages(['method' => __('member_payments.method_required')]);
                }
                $normalized = ManualPayments::normalizeTransactionId($data['transaction_id']);
                $claim = DB::table('payment_transaction_claims')->where('method', $method)->where('normalized_transaction_id', $normalized)->first();
                if ($claim && (int) $claim->payment_order_id !== (int) $locked->id) {
                    throw ValidationException::withMessages(['transaction_id' => __('member_payments.transaction_used')]);
                }
                if (! $claim) {
                    try {
                        DB::table('payment_transaction_claims')->insert(['method' => $method, 'normalized_transaction_id' => $normalized, 'payment_order_id' => $locked->id, 'created_at' => now()]);
                    } catch (QueryException) {
                        throw ValidationException::withMessages(['transaction_id' => __('member_payments.transaction_used')]);
                    }
                }
                $attempt = (int) DB::table('payment_submissions')->where('payment_order_id', $locked->id)->max('attempt') + 1;
                $sender = trim((string) ($data['sender'] ?? ''));
                $id = DB::table('payment_submissions')->insertGetId([
                    'payment_order_id' => $locked->id, 'user_id' => $user->id, 'attempt' => $attempt, 'method' => $method,
                    'payment_account_id' => $account?->id,
                    'account_snapshot' => json_encode($account
                        ? ['method' => $account->method, 'account_title' => $account->account_title, 'account_number' => $account->account_number, 'iban' => $account->iban, 'bank_name' => $account->bank_name]
                        : ['method' => $method]),
                    'transaction_id' => trim($data['transaction_id']), 'sender' => $sender === '' ? null : Crypt::encryptString($sender),
                    'proof_key' => $stored['key'], 'proof_type' => $stored['type'], 'proof_bytes' => $stored['bytes'],
                    'status' => 'under_review', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('payment_orders')->where('id', $locked->id)->update(['status' => 'under_review', 'updated_at' => now()]);
                DB::table('payment_events')->insert(['payment_order_id' => $locked->id, 'payment_submission_id' => $id, 'actor_id' => $user->id, 'action' => 'proof_submitted', 'details' => json_encode(['attempt' => $attempt, 'method' => $method]), 'occurred_at' => now()]);
                $alerts->proofSubmitted($locked, $id, $user);

                return $id;
            });
        } catch (\Throwable $error) {
            $this->proofs->delete($stored['key']);
            if ($error instanceof ValidationException) {
                throw $error;
            }
            report($error);
            throw ValidationException::withMessages(['proof' => __('member_payments.save_failed')]);
        }
        $alerts->flush();

        return DB::table('payment_submissions')->find($submissionId);
    }

    private function assertSubmittable(?object $order): void
    {
        abort_if(! $order, 404);
        if ($order->status === 'under_review') {
            throw ValidationException::withMessages(['proof' => __('member_payments.already_under_review')]);
        }
        if (! in_array($order->status, ['pending_payment', 'rejected'], true) || ($order->expires_at && now()->greaterThan($order->expires_at))) {
            throw ValidationException::withMessages(['proof' => __('member_payments.order_closed')]);
        }
    }
}

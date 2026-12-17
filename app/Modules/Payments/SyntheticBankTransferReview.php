<?php

namespace App\Modules\Payments;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Synthetic test data only; never confirms a bank transfer or grants an entitlement. */
final class SyntheticBankTransferReview
{
    public function reference(User $member, int $orderId): string
    {
        abort_unless(app(SyntheticBankTransferPolicy::class)->issue($member), 403);

        return DB::transaction(function () use ($member, $orderId) {
            $order = DB::table('synthetic_payment_orders')->where('id', $orderId)->where('user_id', $member->id)->lockForUpdate()->first();
            abort_unless($order, 403);
            $existing = DB::table('synthetic_bank_transfer_references')->where('order_id', $orderId)->value('reference');
            if ($existing) {
                return $existing;
            }
            $reference = (string) Str::uuid();
            DB::table('synthetic_bank_transfer_references')->insert(['order_id' => $orderId, 'reference' => $reference, 'created_at' => now()]);

            return $reference;
        });
    }

    public function review(User $reviewer, string $reference, int $amountMinor, string $currency): string
    {
        abort_unless(app(SyntheticBankTransferPolicy::class)->review($reviewer), 403);
        Validator::make(['reference' => $reference, 'amount' => $amountMinor, 'currency' => $currency], [
            'reference' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
        ])->validate();

        return DB::transaction(function () use ($reviewer, $reference, $amountMinor, $currency) {
            $record = DB::table('synthetic_bank_transfer_references as ref')
                ->join('synthetic_payment_orders as orders', 'orders.id', '=', 'ref.order_id')
                ->where('ref.reference', strtolower($reference))->lockForUpdate()
                ->first(['ref.id', 'orders.amount_minor', 'orders.currency']);
            abort_unless($record, 404);
            $outcome = (int) $record->amount_minor === $amountMinor && $record->currency === $currency ? 'fixture_match' : 'fixture_mismatch';
            DB::table('synthetic_bank_transfer_reviews')->insert(['reference_id' => $record->id, 'reviewer_id' => $reviewer->id, 'outcome' => $outcome, 'created_at' => now()]);

            return $outcome;
        });
    }
}

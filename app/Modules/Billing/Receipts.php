<?php

namespace App\Modules\Billing;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Issues one immutable receipt per successful order; issuing again returns the existing receipt. */
final class Receipts
{
    public function issue(object $order, object $submission): object
    {
        $existing = DB::table('payment_receipts')->where('payment_order_id', $order->id)->first();
        if ($existing) {
            return $existing;
        }
        $member = $order->user_id ? DB::table('users')->where('id', $order->user_id)->first(['name']) : null;
        $account = json_decode((string) $submission->account_snapshot, true) ?: [];
        $snapshot = [
            'member_name' => $member->name ?? null,
            'service' => $order->service,
            'plan_code' => $order->plan_code,
            'duration_months' => (int) $order->duration_months,
            'method' => $submission->method,
            'account_title' => $account['account_title'] ?? null,
            'transaction_id' => $submission->transaction_id,
            'amount_minor' => (int) $order->amount_minor,
            'discount_minor' => (int) $order->discount_minor,
            'total_minor' => (int) $order->total_minor,
            'currency' => $order->currency,
            'paid_at' => (string) ($order->paid_at ?? now()),
        ];
        for ($try = 0; $try < 5; $try++) {
            $number = 'BHM-RCP-'.now('Asia/Karachi')->format('Ymd').'-'.Str::upper(Str::random(6));
            try {
                DB::table('payment_receipts')->insert([
                    'receipt_number' => $number, 'payment_order_id' => $order->id, 'payment_submission_id' => $submission->id,
                    'user_id' => $order->user_id, 'snapshot' => json_encode($snapshot), 'issued_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return DB::table('payment_receipts')->where('payment_order_id', $order->id)->first();
            } catch (QueryException $error) {
                $existing = DB::table('payment_receipts')->where('payment_order_id', $order->id)->first();
                if ($existing) {
                    return $existing;
                }
                if ($try === 4) {
                    throw $error;
                }
            }
        }

        throw new \LogicException('Receipt number could not be generated.');
    }

    /** Builds the English PDF from the receipt snapshot taken at approval. */
    public function pdf(object $receipt, object $order): string
    {
        $snapshot = json_decode((string) $receipt->snapshot, true) ?: [];
        $en = fn (string $key, array $replace = []) => trans($key, $replace, 'en');
        $money = fn (int $minor) => ($snapshot['currency'] ?? 'PKR').' '.ManualPayments::formatMinor($minor);
        $date = fn ($value) => Carbon::parse($value)->timezone('Asia/Karachi')->locale('en')->format('d M Y, h:i A').' (PKT)';
        $name = trim((string) ($snapshot['member_name'] ?? ''));
        $member = $name !== '' && ReceiptPdf::isRepresentable($name) ? $name : $en('member_payments.receipt.member_fallback');
        $service = $en('member_payments.plan_label', ['plan' => $en('member_membership.'.($snapshot['plan_code'] ?? $order->plan_code)), 'months' => $snapshot['duration_months'] ?? $order->duration_months]);
        $rows = [
            [$en('member_payments.receipt.number'), $receipt->receipt_number],
            [$en('member_payments.receipt.issued'), $date($receipt->issued_at)],
            [$en('member_payments.reference'), $order->reference],
            [$en('member_payments.transaction_id'), (string) ($snapshot['transaction_id'] ?? '')],
            [$en('member_payments.receipt.member'), $member],
            [$en('member_payments.service'), $service],
            [$en('member_payments.method'), $en('member_payments.methods.'.($snapshot['method'] ?? 'bank_transfer'))],
        ];
        if (! empty($snapshot['account_title'])) {
            $rows[] = [$en('member_payments.receipt.paid_to'), (string) $snapshot['account_title']];
        }
        $rows[] = [$en('member_payments.receipt.payment_date'), $date($snapshot['paid_at'] ?? $order->paid_at ?? $receipt->issued_at)];
        $whatsapp = (string) config('services.whatsapp.number');
        $contact = array_filter([
            preg_match('/\A[1-9][0-9]{7,14}\z/', $whatsapp) ? 'WhatsApp +'.$whatsapp : null,
            rtrim((string) config('app.url'), '/') ?: null,
        ]);

        return (new ReceiptPdf)->render(
            $en('member_payments.receipt.title'),
            $receipt->receipt_number,
            $en('member_payments.receipt.status_paid'),
            $rows,
            [
                [$en('member_payments.package_price'), $money((int) ($snapshot['amount_minor'] ?? $order->amount_minor))],
                [$en('member_payments.discount'), '- '.$money((int) ($snapshot['discount_minor'] ?? $order->discount_minor))],
                [$en('member_payments.receipt.total_paid'), $money((int) ($snapshot['total_minor'] ?? $order->total_minor)), true],
            ],
            [$en('member_payments.receipt.footer'), $en('member_payments.receipt.contact', ['contact' => implode('  |  ', $contact)])],
            public_path('images/brand/logo-white.png'),
        );
    }

    /** Receipt for a successful order, issued on first use for orders approved before receipts existed. */
    public function forOrder(object $order): ?object
    {
        if ($order->status !== 'successful') {
            return null;
        }
        $receipt = DB::table('payment_receipts')->where('payment_order_id', $order->id)->first();
        if ($receipt) {
            return $receipt;
        }
        $submission = DB::table('payment_submissions')->where('payment_order_id', $order->id)->where('status', 'approved')->orderByDesc('attempt')->first();

        return $submission ? DB::transaction(fn () => $this->issue($order, $submission)) : null;
    }
}

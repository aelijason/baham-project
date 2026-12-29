<?php

namespace App\Modules\Billing;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Administrator decisions run under row locks so a double click or two admins activate a service only once. */
final class ReviewService
{
    public function __construct(private readonly Subscriptions $subscriptions, private readonly Receipts $receipts) {}

    /** @return bool true when this call approved the payment, false when it was already approved */
    public function approve(User $admin, int $submissionId): bool
    {
        $alerts = app(PaymentAlerts::class);
        $approved = DB::transaction(function () use ($admin, $submissionId, $alerts): bool {
            $submission = DB::table('payment_submissions')->where('id', $submissionId)->lockForUpdate()->first();
            abort_if(! $submission, 404);
            $order = DB::table('payment_orders')->where('id', $submission->payment_order_id)->lockForUpdate()->first();
            if ($submission->status === 'approved') {
                return false;
            }
            if ($submission->status !== 'under_review' || $order->status !== 'under_review') {
                throw ValidationException::withMessages(['decision' => __('admin_payments.not_reviewable')]);
            }
            DB::table('payment_submissions')->where('id', $submission->id)->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'updated_at' => now()]);
            DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'successful', 'paid_at' => now(), 'updated_at' => now()]);
            if ($order->service === 'membership' && $order->user_id) {
                $this->subscriptions->activate($order);
            }
            $paidOrder = DB::table('payment_orders')->where('id', $order->id)->first();
            $this->receipts->issue($paidOrder, DB::table('payment_submissions')->where('id', $submission->id)->first());
            DB::table('payment_events')->insert(['payment_order_id' => $order->id, 'payment_submission_id' => $submission->id, 'actor_id' => $admin->id, 'action' => 'payment_approved', 'details' => json_encode(['funds_confirmed' => true]), 'occurred_at' => now()]);
            $alerts->decision($order, $submission->id, 'approved');
            $this->markAlertsRead($submission->id);

            return true;
        });
        $alerts->flush();

        return $approved;
    }

    public function reject(User $admin, int $submissionId, string $reason): void
    {
        $alerts = app(PaymentAlerts::class);
        DB::transaction(function () use ($admin, $submissionId, $reason, $alerts): void {
            $submission = DB::table('payment_submissions')->where('id', $submissionId)->lockForUpdate()->first();
            abort_if(! $submission, 404);
            $order = DB::table('payment_orders')->where('id', $submission->payment_order_id)->lockForUpdate()->first();
            if ($submission->status !== 'under_review' || $order->status !== 'under_review') {
                throw ValidationException::withMessages(['decision' => __('admin_payments.not_reviewable')]);
            }
            DB::table('payment_submissions')->where('id', $submission->id)->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => $reason, 'updated_at' => now()]);
            // The member gets a fresh window to correct and resubmit on the same order.
            DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'rejected', 'expires_at' => now()->addHours(max(1, (int) config('payments.order_expiry_hours'))), 'updated_at' => now()]);
            DB::table('payment_events')->insert(['payment_order_id' => $order->id, 'payment_submission_id' => $submission->id, 'actor_id' => $admin->id, 'action' => 'payment_rejected', 'details' => null, 'occurred_at' => now()]);
            $alerts->decision($order, $submission->id, 'rejected');
            $this->markAlertsRead($submission->id);
        });
        $alerts->flush();
    }

    private function markAlertsRead(int $submissionId): void
    {
        DB::table('admin_notifications')->where('source_type', 'payment_submission')->where('source_id', (string) $submissionId)
            ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
    }
}

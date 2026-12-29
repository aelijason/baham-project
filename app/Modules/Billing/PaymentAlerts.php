<?php

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\MemberNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records dashboard notifications and email outbox rows inside the caller's transaction.
 * Emails are dispatched to the queue only after commit, so a mail failure never undoes the payment action.
 */
final class PaymentAlerts
{
    /** @var list<int> */
    private array $outbox = [];

    public function __construct(private readonly MemberNotifier $memberNotifier) {}

    public function proofSubmitted(object $order, int $submissionId, User $member): void
    {
        $admins = User::query()->where('role', Role::Admin->value)->whereNotNull('email_verified_at')->get(['id', 'email']);
        foreach ($admins as $admin) {
            DB::table('admin_notifications')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'recipient_id' => $admin->id, 'event' => 'payment_proof_submitted',
                'source_type' => 'payment_submission', 'source_id' => (string) $submissionId,
                'dedupe_key' => 'payment-submitted:'.$submissionId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $address = trim((string) config('payments.admin_alert_email'));
        if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL)) {
            $this->queueMail('payment-submitted:'.$submissionId.':alert', null, $address, 'admin_proof_submitted', $order->id);
        } else {
            foreach ($admins as $admin) {
                $this->queueMail('payment-submitted:'.$submissionId.':admin:'.$admin->id, $admin->id, null, 'admin_proof_submitted', $order->id);
            }
        }
        $this->memberNotifier->record($member, 'payment_submitted', 'payment-submitted:'.$submissionId, (string) $order->id);
    }

    public function decision(object $order, int $submissionId, string $decision): void
    {
        $member = $order->user_id ? User::query()->find($order->user_id) : null;
        if (! $member) {
            return;
        }
        $event = $decision === 'approved' ? 'payment_approved' : 'payment_rejected';
        $this->memberNotifier->record($member, $event, 'payment-'.$decision.':'.$submissionId, (string) $order->id);
        $this->queueMail('payment-'.$decision.':'.$submissionId, $member->id, null, 'member_'.$decision, $order->id);
    }

    /**
     * Queues a receipt email to the member's own account address. Requests within the same
     * ten-minute window share one outbox row, so repeated clicks send a single email.
     *
     * @return bool false when the receipt was already queued in this window
     */
    public function receiptRequested(object $order, User $member): bool
    {
        $before = count($this->outbox);
        $this->queueMail('receipt-email:'.$order->id.':'.intdiv(now()->getTimestamp(), 600), $member->id, null, 'member_receipt', $order->id);

        return count($this->outbox) > $before;
    }

    /** Dispatches queued emails for rows created in the committed transaction. */
    public function flush(): void
    {
        $ids = $this->outbox;
        $this->outbox = [];
        foreach ($ids as $id) {
            try {
                SendPaymentMail::dispatch($id);
            } catch (\Throwable $error) {
                // The row stays pending and is retried by the scheduled baham:payment-mail command.
                report($error);
            }
        }
    }

    private function queueMail(string $key, ?int $userId, ?string $email, string $template, int $orderId): void
    {
        $inserted = DB::table('payment_mail_outbox')->insertOrIgnore([
            'dedupe_key' => $key, 'recipient_user_id' => $userId, 'recipient_email' => $email, 'template' => $template,
            'payment_order_id' => $orderId, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($inserted) {
            $this->outbox[] = (int) DB::table('payment_mail_outbox')->where('dedupe_key', $key)->value('id');
        }
    }
}

<?php

namespace App\Modules\Billing;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Contains only the reference, service, amount and a login-protected link. */
final class PaymentEmail extends Notification
{
    use Queueable;

    public function __construct(public readonly string $template, public readonly object $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = 'member_payments.email.'.$this->template;
        $isAdmin = $this->template === 'admin_proof_submitted';
        $amount = 'PKR '.ManualPayments::formatMinor((int) $this->order->total_minor);
        $service = __('member_payments.plan_label', ['plan' => __('member_membership.'.$this->order->plan_code), 'months' => $this->order->duration_months]);

        $receipt = $isAdmin ? null : DB::table('payment_receipts')->where('payment_order_id', $this->order->id)->first(['receipt_number', 'issued_at']);
        $message = (new MailMessage)->subject(__($key.'.subject', ['reference' => $this->order->reference]))
            ->line(__($key.'.body'));
        if ($receipt) {
            $message->line(__('member_payments.receipt.number').': '.$receipt->receipt_number);
        }
        $message->line(__('member_payments.reference').': '.$this->order->reference)
            ->line(__('member_payments.service').': '.$service)
            ->line(__('member_payments.amount').': '.$amount);
        if ($receipt) {
            $message->line(__('member_payments.receipt.issued').': '.Carbon::parse($receipt->issued_at)->timezone('Asia/Karachi')->translatedFormat('d M Y, h:i A'));
        }

        return $message->action(__($key.'.action'), $isAdmin ? route('admin.payments.index', ['q' => $this->order->reference]) : route('member.payments.order', $this->order->reference))
            ->line(__('member_payments.email.login_note'));
    }
}

<?php

namespace App\Modules\Billing;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Sends one outbox row at most once. Proof files are never attached. */
final class SendPaymentMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public readonly int $outboxId) {}

    public function handle(): void
    {
        $claimed = DB::table('payment_mail_outbox')->where('id', $this->outboxId)->where('status', 'pending')
            ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $row = DB::table('payment_mail_outbox')->find($this->outboxId);
        $order = DB::table('payment_orders')->find($row->payment_order_id);
        try {
            $user = $row->recipient_user_id ? User::query()->find($row->recipient_user_id) : null;
            if ($row->recipient_user_id && ! $user) {
                DB::table('payment_mail_outbox')->where('id', $row->id)->update(['status' => 'skipped', 'updated_at' => now()]);

                return;
            }
            $message = new PaymentEmail($row->template, $order);
            if ($user) {
                $user->notifyNow($message->locale($user->locale ?: 'en'));
            } else {
                Notification::route('mail', $row->recipient_email)->notifyNow($message->locale(config('app.locale', 'en')));
            }
            DB::table('payment_mail_outbox')->where('id', $row->id)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $error) {
            DB::table('payment_mail_outbox')->where('id', $row->id)->update(['status' => 'pending', 'updated_at' => now()]);
            throw $error;
        }
    }

    public function failed(?\Throwable $error): void
    {
        DB::table('payment_mail_outbox')->where('id', $this->outboxId)->whereIn('status', ['pending', 'sending'])
            ->update(['status' => 'failed', 'failed_at' => now(), 'updated_at' => now()]);
        report(new \RuntimeException('A payment email could not be sent.'));
    }
}

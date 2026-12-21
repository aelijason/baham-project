<?php

namespace App\Modules\Identity\Jobs;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Notifications\AdminEmailChangeNotice;
use App\Modules\Identity\Notifications\AdminSecurityNotice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class DeliverAdminSecurityNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 45;

    public function __construct(public string $notificationId) {}

    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600];
    }

    public function handle(): void
    {
        $claimed = DB::table('admin_security_deliveries')->where('notification_id', $this->notificationId)
            ->whereIn('mail_status', ['queued', 'retrying'])
            ->update(['mail_status' => 'processing', 'processing_started_at' => now(), 'updated_at' => now(), 'attempt_count' => DB::raw('attempt_count + 1'), 'cycle_attempt_count' => DB::raw('cycle_attempt_count + 1')]);
        if (! $claimed) {
            return;
        }
        $delivery = DB::table('admin_security_deliveries')->where('notification_id', $this->notificationId)->first();
        $notification = DB::table('notifications')->where('id', $this->notificationId)->where('type', AdminSecurityNotice::class)->first();
        if (! $notification || ! $delivery?->recipient) {
            $this->updateState('failed', 'missing_recipient');

            return;
        }
        if ($notification->notifiable_type !== (new User)->getMorphClass() || ! User::query()->whereKey($notification->notifiable_id)->where('role', Role::Admin->value)->exists()) {
            $this->updateState('failed', 'account_unavailable');

            return;
        }
        $data = json_decode($notification->data, true, 512, JSON_THROW_ON_ERROR);
        if (! ($data['mandatory'] ?? true) && ! (bool) (DB::table('admin_display_preferences')->where('user_id', $notification->notifiable_id)->value('photo_activity_email') ?? true)) {
            $this->updateState('disabled', null);

            return;
        }
        if (config('mail.default') !== 'smtp' || (app()->environment('testing') && ! config('identity.admin_security_test_delivery', false))) {
            if ($delivery->cycle_attempt_count >= $this->tries) {
                $this->updateState('failed', 'configuration');

                return;
            }
            $this->updateState('retrying', 'configuration');
            $this->release($this->backoff()[min($delivery->cycle_attempt_count - 1, 4)]);

            return;
        }
        try {
            $address = Crypt::decryptString($delivery->recipient);
        } catch (\Throwable) {
            $this->updateState('failed', 'recipient_unavailable');

            return;
        }
        try {
            $notice = match ($data['event'] ?? '') {
                'email_requested' => new AdminEmailChangeNotice('requested'),
                'email_changed' => new AdminEmailChangeNotice('completed'),
                default => new AdminSecurityNotice($data['title'], $data['description']),
            };
            Notification::route('mail', $address)->notify($notice);
            $this->updateState('sent', null);
        } catch (\Throwable) {
            // SMTP can accept a message before the client observes a failure.
            $this->updateState('failed', 'uncertain');
        }
    }

    private function updateState(string $state, ?string $failure): void
    {
        $values = ['mail_status' => $state, 'failure_kind' => $failure, 'processing_started_at' => null, 'updated_at' => now()];
        if ($state === 'sent' || $state === 'disabled' || ($state === 'failed' && $failure !== 'configuration')) {
            $values['recipient'] = null;
        }
        DB::transaction(function () use ($state, $failure, $values): void {
            $delivery = DB::table('admin_security_deliveries')->where('notification_id', $this->notificationId)->lockForUpdate()->first();
            if (! $delivery || $delivery->mail_status !== 'processing') {
                return;
            }
            DB::table('admin_security_deliveries')->where('notification_id', $this->notificationId)->update($values);
            DB::table('admin_security_delivery_attempts')->insertOrIgnore(['notification_id' => $this->notificationId, 'attempt_number' => $delivery->attempt_count, 'outcome' => $state, 'failure_kind' => $failure, 'occurred_at' => now()]);
        });
    }
}

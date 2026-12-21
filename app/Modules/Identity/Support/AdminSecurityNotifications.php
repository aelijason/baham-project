<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Jobs\DeliverAdminSecurityNotification;
use App\Modules\Identity\Notifications\AdminSecurityNotice;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class AdminSecurityNotifications
{
    private const EVENTS = [
        'password_changed' => ['Password changed', 'Your administrator password was changed.', true],
        'mfa_enabled' => ['Two-factor authentication enabled', 'Two-factor authentication was enabled for your administrator account.', true],
        'recovery_regenerated' => ['Recovery codes regenerated', 'Your administrator recovery codes were regenerated.', true],
        'recovery_used' => ['Recovery code used', 'A recovery code was used for your administrator account.', true],
        'email_requested' => ['Email change requested', 'A change to your administrator email address was requested.', true],
        'email_changed' => ['Email address changed', 'Your administrator email address was changed.', true],
        'phone_changed' => ['Phone number changed', 'Your administrator account phone number was changed.', true],
        'session_revoked' => ['Session signed out', 'An administrator account session was signed out.', true],
        'sessions_revoked' => ['Other sessions signed out', 'Your other administrator sessions were signed out.', true],
        'photo_updated' => ['Profile photograph updated', 'Your administrator profile photograph was updated.', false],
        'photo_removed' => ['Profile photograph removed', 'Your administrator profile photograph was removed.', false],
    ];

    private const AUDIT_ACTIONS = [
        'password_changed' => 'password_changed', 'mfa_enabled' => 'admin_mfa_enabled',
        'recovery_regenerated' => 'admin_mfa_codes_rotated', 'recovery_used' => 'admin_recovery_used',
        'email_requested' => 'admin_email_requested', 'email_changed' => 'admin_email_changed',
        'phone_changed' => 'admin_phone_updated', 'session_revoked' => 'session_revoked',
        'sessions_revoked' => 'sessions_revoked', 'photo_updated' => 'admin_photo_updated', 'photo_removed' => 'admin_photo_removed',
    ];

    // Call within the same transaction as the corresponding security audit event.
    public function record(User $user, string $event, int $auditId, ?string $previousAddress = null): string
    {
        if ($user->role !== Role::Admin || ! isset(self::EVENTS[$event]) || $auditId < 1
            || ! DB::table('admin_access_events')->where('id', $auditId)->where('actor_id', $user->id)->where('action', self::AUDIT_ACTIONS[$event])->exists()) {
            throw new InvalidArgumentException('Unsupported administrator security event.');
        }
        [$title, $description, $mandatory] = self::EVENTS[$event];
        $hash = md5('baham-admin-security:'.$auditId.':'.$event);
        $id = substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-'.substr($hash, 12, 4).'-'.substr($hash, 16, 4).'-'.substr($hash, 20, 12);
        $inserted = DB::table('notifications')->insertOrIgnore([
            'id' => $id, 'type' => AdminSecurityNotice::class, 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
            'data' => json_encode(['title' => $title, 'description' => $description, 'category' => 'account_security', 'priority' => $mandatory ? 'high' : 'normal', 'mandatory' => $mandatory, 'destination' => 'admin.settings.security', 'event' => $event, 'occurred_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($inserted) {
            $optionalEmail = $mandatory || (bool) (DB::table('admin_display_preferences')->where('user_id', $user->id)->value('photo_activity_email') ?? true);
            if ($previousAddress !== null && ($event !== 'email_changed' || ! filter_var($previousAddress, FILTER_VALIDATE_EMAIL))) {
                throw new InvalidArgumentException('Invalid prior notification address.');
            }
            DB::table('admin_security_deliveries')->insert(['notification_id' => $id, 'mail_status' => $optionalEmail ? 'pending' : 'disabled', 'recipient' => $optionalEmail ? Crypt::encryptString($previousAddress ?? $user->email) : null, 'updated_at' => now()]);
            if ($optionalEmail) {
                DB::afterCommit(fn () => $this->enqueue($id));
            }
        }

        return $id;
    }

    public function enqueue(string $id): bool
    {
        try {
            if (! DB::table('admin_security_deliveries')->where('notification_id', $id)->where('mail_status', 'pending')->update(['mail_status' => 'sending', 'queue_job_id' => null, 'updated_at' => now()])) {
                return false;
            }
            DB::table('admin_security_deliveries')->where('notification_id', $id)->where('mail_status', 'sending')->update(['mail_status' => 'queued', 'updated_at' => now()]);
            $jobId = Bus::dispatch((new DeliverAdminSecurityNotification($id))->onConnection('database')->onQueue('admin-security'));
            DB::table('admin_security_deliveries')->where('notification_id', $id)->where('mail_status', 'queued')->update(['queue_job_id' => $jobId, 'updated_at' => now()]);

            return true;
        } catch (\Throwable) {
            try {
                DB::table('admin_security_deliveries')->where('notification_id', $id)->whereIn('mail_status', ['sending', 'queued'])->update(['mail_status' => 'pending', 'failure_kind' => 'queue', 'updated_at' => now()]);
            } catch (\Throwable) {
                // The account operation has already committed.
            }

            return false;
        }
    }

    public function reconcile(): int
    {
        // Jobs may be duplicated safely: only one can atomically claim a queued record.
        $staleProcessing = DB::table('admin_security_deliveries')->where('mail_status', 'processing')->where('processing_started_at', '<', now()->subMinutes(5))->limit(100)->get(['notification_id', 'attempt_count']);
        foreach ($staleProcessing as $delivery) {
            DB::transaction(function () use ($delivery): void {
                $changed = DB::table('admin_security_deliveries')->where('notification_id', $delivery->notification_id)->where('mail_status', 'processing')->where('processing_started_at', '<', now()->subMinutes(5))
                    ->update(['mail_status' => 'failed', 'failure_kind' => 'uncertain', 'recipient' => null, 'updated_at' => now()]);
                if ($changed) {
                    DB::table('admin_security_delivery_attempts')->insertOrIgnore(['notification_id' => $delivery->notification_id, 'attempt_number' => $delivery->attempt_count, 'outcome' => 'failed', 'failure_kind' => 'uncertain', 'occurred_at' => now()]);
                }
            });
        }
        DB::table('admin_security_deliveries')->where('mail_status', 'sending')->where('updated_at', '<', now()->subMinutes(5))
            ->update(['mail_status' => 'pending', 'failure_kind' => 'queue', 'updated_at' => now()]);
        $staleQueued = DB::table('admin_security_deliveries')->where('mail_status', 'queued')->where('updated_at', '<', now()->subMinutes(10))->limit(100)->get(['notification_id', 'queue_job_id']);
        foreach ($staleQueued as $delivery) {
            $jobs = DB::connection(config('queue.connections.database.connection'))->table(config('queue.connections.database.table', 'jobs'))->where('queue', 'admin-security');
            $exists = (clone $jobs)->where('payload', 'like', '%'.$delivery->notification_id.'%')->exists();
            if (! $exists) {
                DB::table('admin_security_deliveries')->where('notification_id', $delivery->notification_id)->where('mail_status', 'queued')->where('updated_at', '<', now()->subMinutes(10))
                    ->update(['mail_status' => 'pending', 'failure_kind' => 'queue', 'updated_at' => now()]);
            }
        }
        // A released database job can receive a new queue ID. Search by the
        // non-secret notification ID before recovering a long-stale retry.
        $staleRetrying = DB::table('admin_security_deliveries')->where('mail_status', 'retrying')->where('updated_at', '<', now()->subMinutes(70))->limit(100)->get(['notification_id']);
        foreach ($staleRetrying as $delivery) {
            $exists = DB::connection(config('queue.connections.database.connection'))->table(config('queue.connections.database.table', 'jobs'))
                ->where('queue', 'admin-security')->where('payload', 'like', '%'.$delivery->notification_id.'%')->exists();
            if (! $exists) {
                DB::table('admin_security_deliveries')->where('notification_id', $delivery->notification_id)->where('mail_status', 'retrying')->where('updated_at', '<', now()->subMinutes(70))
                    ->update(['mail_status' => 'pending', 'failure_kind' => 'queue', 'updated_at' => now()]);
            }
        }
        $ids = DB::table('admin_security_deliveries')->where('mail_status', 'pending')->orderBy('updated_at')->limit(100)->pluck('notification_id');
        $queued = 0;
        foreach ($ids as $id) {
            $queued += (int) $this->enqueue($id);
        }

        return $queued;
    }
}

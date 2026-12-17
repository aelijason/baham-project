<?php

namespace App\Modules\Verification\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeliverIdentityUpdates
{
    public function deliver(int $limit = 50): int
    {
        if (app()->environment('production') && (! config('identity.real_verification_enabled') || ! config('identity.data_lifecycle_ready'))) {
            return 0;
        }
        $sent = 0;
        $entries = DB::table('identity_verification_notifications')->where('email_status', 'pending')->orderBy('id')->limit($limit)->get();
        foreach ($entries as $entry) {
            $user = User::query()->find($entry->user_id);
            if (! $user || (! app()->environment('production') && ! str_ends_with(strtolower($user->email), '@example.test'))) {
                continue;
            }
            if (! DB::table('identity_verification_notifications')->where('id', $entry->id)->where('email_status', 'pending')->update(['email_status' => 'sending'])) {
                continue;
            }
            try {
                $user->notify((new IdentityReviewUpdate($entry->event_type))->locale($user->locale ?: 'en'));
                DB::table('identity_verification_notifications')->where('id', $entry->id)->update(['email_status' => 'sent']);
                $sent++;
            } catch (\Throwable) {
                DB::table('identity_verification_notifications')->where('id', $entry->id)->update(['email_status' => 'failed']);
                report(new \RuntimeException('An identity verification update email could not be sent.'));
            }
        }

        return $sent;
    }
}

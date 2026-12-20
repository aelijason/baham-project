<?php

namespace App\Modules\Notifications;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class MemberNotifier
{
    /** Called inside the source transaction, after its authorized state change. */
    public function record(User $recipient, string $event, string $dedupeKey, ?string $sourceId = null, ?int $actorId = null): void
    {
        $definition = NotificationCatalog::definition($event);
        if (! $definition || $recipient->role?->value !== 'member' || ! $recipient->hasVerifiedEmail() || strlen($dedupeKey) > 160) {
            return;
        }
        $preference = $definition[2];
        if ($preference) {
            $details = MemberProfileDetails::query()->where('user_id', $recipient->id)->first();
            if (in_array(data_get($details?->data, 'notifications.'.$preference), [false, 0, '0'], true)) {
                return;
            }
        }
        try {
            DB::table('member_notifications')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'recipient_id' => $recipient->id,
                'actor_id' => $actorId,
                'event' => $event,
                'category' => $definition[0],
                'priority' => $definition[1],
                'source_type' => $definition[4],
                'source_id' => $sourceId,
                'dedupe_key' => $dedupeKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Member notification could not be recorded.', ['event' => $event, 'exception' => get_class($exception)]);
        }
    }
}

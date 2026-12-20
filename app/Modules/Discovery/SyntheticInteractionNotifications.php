<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Notifications\MemberNotifier;
use App\Modules\Profiles\Models\MemberProfileDetails;
use Illuminate\Support\Facades\DB;

/** Minimal in-app events; call within the source transaction. */
final class SyntheticInteractionNotifications
{
    private const PREFERENCES = ['interest_received' => 'new_interest', 'interest_accepted' => 'mutual_match', 'photo_requested' => 'photo_access', 'photo_approved' => 'photo_access', 'photo_declined' => 'photo_access'];

    public function record(User $recipient, User $actor, string $event, int $sourceId): void
    {
        $preference = self::PREFERENCES[$event] ?? null;
        if (! $preference || ! app(SyntheticSearchAccess::class)->viewerAllowed($recipient) || ! app(SyntheticSearchAccess::class)->candidateAllowed($recipient, $actor)) {
            return;
        }
        $details = MemberProfileDetails::query()->where('user_id', $recipient->id)->first();
        app(MemberNotifier::class)->record($recipient, $event, $event.':'.$sourceId, (string) $sourceId, $actor->id);
        if (! in_array(data_get($details?->data, 'notifications.'.$preference), [true, 1, '1'], true)) {
            return;
        }
        DB::table('member_interaction_notifications')->insertOrIgnore(['recipient_id' => $recipient->id, 'actor_id' => $actor->id, 'event' => $event, 'source_id' => $sourceId, 'created_at' => now()]);
    }

    public function visible(User $recipient, object $notification): bool
    {
        $preference = self::PREFERENCES[$notification->event] ?? null;
        $actor = User::query()->find($notification->actor_id);
        $details = MemberProfileDetails::query()->where('user_id', $recipient->id)->first();
        if ((int) $notification->recipient_id !== (int) $recipient->id || ! $preference || ! in_array(data_get($details?->data, 'notifications.'.$preference), [true, 1, '1'], true) || ! $actor || ! app(SyntheticSearchAccess::class)->candidateAllowed($recipient, $actor)) {
            return false;
        }
        $index = DB::table('profile_search_index')->where('user_id', $actor->id)->first();

        return $index && app(ProfileSearchIndex::class)->isCurrent($actor, $index);
    }
}

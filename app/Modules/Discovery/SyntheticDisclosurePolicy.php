<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Fictional fixtures only. Never grants access to real contact details or photographs. */
final class SyntheticDisclosurePolicy
{
    public function allows(User $viewer, int $matchId, string $owner, string $kind): bool
    {
        if (! in_array($owner, ['viewer', 'example'], true)
            || ! in_array($kind, ['contact', 'photo'], true)
            || ! app(SyntheticConversationPolicy::class)->access($viewer, $matchId)) {
            return false;
        }

        $consent = DB::table('synthetic_disclosure_consents')->where('match_id', $matchId)->first();
        $column = $owner.'_'.$kind;

        return $consent !== null && (bool) $consent->{$column};
    }
}

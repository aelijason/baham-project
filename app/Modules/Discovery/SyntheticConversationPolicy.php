<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Payment flags are fabricated fixtures, never financial evidence. */
final class SyntheticConversationPolicy
{
    public function access(User $user, int $matchId): bool
    {
        if (! app()->environment('testing') || ! app(SyntheticDiscoveryPolicy::class)->view($user)) {
            return false;
        }
        $match = DB::table('synthetic_matches as match')
            ->join('synthetic_match_requests as request', 'request.id', '=', 'match.request_id')
            ->join('synthetic_chat_payment_fixtures as payment', 'payment.match_id', '=', 'match.id')
            ->where('match.id', $matchId)->where('match.user_id', $user->id)
            ->whereColumn('request.user_id', 'match.user_id')->whereColumn('request.fixture_id', 'match.fixture_id')
            ->where('request.status', 'accepted')->where('payment.test_viewer_confirmed', true)
            ->where('payment.test_example_confirmed', true)->first(['match.fixture_id']);

        return $match !== null && app(SyntheticInteractionPolicy::class)->access($user, $match->fixture_id);
    }
}

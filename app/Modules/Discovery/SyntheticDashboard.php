<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Counts only the signed-in synthetic account's test activity. */
final class SyntheticDashboard
{
    public function forUser(User $user): array
    {
        Gate::forUser($user)->authorize('view-synthetic-discovery');
        $userId = $user->id;
        $profileComplete = DB::table('profiles')->where('user_id', $userId)->whereNotNull('completed_at')->exists();
        $verification = DB::table('synthetic_verifications')->where('user_id', $userId)->value('status');

        return [
            'likes' => DB::table('synthetic_discovery_likes')->where('user_id', $userId)->count(),
            'pending' => DB::table('synthetic_match_requests')->where('user_id', $userId)->where('status', 'pending')->where('expires_at', '>', now())->count(),
            'matches' => DB::table('synthetic_matches')->where('user_id', $userId)->count(),
            'updates' => DB::table('synthetic_request_notifications')->where('user_id', $userId)->count(),
            'unread' => DB::table('synthetic_request_notifications')->where('user_id', $userId)->whereNull('read_at')->count(),
            'profile_complete' => $profileComplete,
            'verification' => in_array($verification, ['pending', 'approved', 'rejected'], true) ? $verification : 'none',
        ];
    }
}

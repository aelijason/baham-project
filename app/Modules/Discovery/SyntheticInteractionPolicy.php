<?php

namespace App\Modules\Discovery;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SyntheticInteractionPolicy
{
    public function access(User $user, int $fixtureId): bool
    {
        if (! app(SyntheticDiscoveryPolicy::class)->view($user)) {
            return false;
        }
        if (DB::table('synthetic_account_blocks')->where('user_id', $user->id)->where('fixture_id', $fixtureId)->exists()) {
            return false;
        }
        $viewer = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-viewer')->where('fixture_group', 'demo-v1')->value('id');

        return $viewer !== null && app(SyntheticEligibility::class)->candidates($viewer)->contains('id', $fixtureId);
    }
}

<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use Illuminate\Support\Facades\DB;

/** Test fixtures only. Never grants access to actual member activity or private data. */
final class SyntheticEntitlementPolicy
{
    public function allows(User $user, string $feature, bool $anonymous, bool $visibilityAllowed): bool
    {
        if (! app()->environment('testing') || ! app(SyntheticDiscoveryPolicy::class)->view($user)
            || ! in_array($feature, ['visitor_identity', 'incoming_like'], true)
            || $anonymous || ! $visibilityAllowed) {
            return false;
        }

        $packages = $feature === 'visitor_identity' ? ['basic', 'standard', 'premium'] : ['standard', 'premium'];

        return DB::table('synthetic_subscriptions')->where('user_id', $user->id)->whereIn('package', $packages)
            ->where('starts_at', '<=', now())->where('expires_at', '>', now())->exists();
    }
}

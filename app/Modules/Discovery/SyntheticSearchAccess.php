<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Carbon\CarbonImmutable;

/** Member access is independent of account email or mail transport. */
final class SyntheticSearchAccess
{
    public function viewerAllowed(User $viewer): bool
    {
        try {
            $adult = $viewer->adult_declared_at && $viewer->birth_date
                && CarbonImmutable::parse($viewer->birth_date)->startOfDay()->lte(CarbonImmutable::today('Asia/Karachi')->subYears(18));
        } catch (\Throwable) {
            $adult = false;
        }

        return $viewer->role === Role::Member && $viewer->hasVerifiedEmail()
            && $adult && ! $viewer->member_deactivated_at && ! $viewer->suspended_at;
    }

    public function candidateAllowed(User $viewer, User $candidate): bool
    {
        return $this->viewerAllowed($viewer)
            && ! $viewer->is($candidate)
            && ! app(MemberBlocks::class)->existsBetween($viewer, $candidate)
            && app(ProfileDiscoveryEligibility::class)->eligible($candidate);
    }
}

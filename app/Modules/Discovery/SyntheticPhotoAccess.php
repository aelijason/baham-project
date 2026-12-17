<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Verification\ReviewBadge;
use Illuminate\Support\Facades\DB;

/** Owner settings and a separate explicit grant are required for every image. */
final class SyntheticPhotoAccess
{
    public function requestPermitted(User $requester, User $owner): bool
    {
        if (! app(SyntheticSearchAccess::class)->candidateAllowed($requester, $owner) || ! app(ProfileDiscoveryEligibility::class)->eligible($requester)) {
            return false;
        }
        $privacy = MemberProfileDetails::query()->where('user_id', $owner->id)->first();
        $visibility = data_get($privacy?->data, 'privacy.photo_visibility', 'hidden');
        if ($visibility === 'approved') {
            return true;
        }
        if ($visibility === 'verified') {
            $review = DB::table('identity_verifications')->where('user_id', $requester->id)->first();

            return ReviewBadge::key($review, $requester->identity_verified_at) !== null;
        }

        return false;
    }

    public function granted(User $requester, User $owner): bool
    {
        if (! $this->requestPermitted($requester, $owner)) {
            return false;
        }
        $row = DB::table('profile_search_index')->where('user_id', $owner->id)->first();

        return $row && app(ProfileSearchIndex::class)->isCurrent($owner, $row)
            && DB::table('member_photo_access_requests')->where('requester_id', $requester->id)->where('owner_id', $owner->id)->where('status', 'approved')->exists();
    }
}

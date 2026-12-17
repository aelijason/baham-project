<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Real-member eligibility; callers must additionally enforce viewer-specific blocks and privacy. */
final class ProfileDiscoveryEligibility
{
    public function reasons(User $member): array
    {
        $profile = Profile::query()->where('user_id', $member->id)->first();
        $details = MemberProfileDetails::query()->where('user_id', $member->id)->first();
        $hasPhoto = MemberProfilePhoto::query()->where('user_id', $member->id)->where('status', 'approved')->exists();
        $hasConsent = DB::table('profile_publication_consents')->where('user_id', $member->id)->whereNotNull('consented_at')->whereNull('withdrawn_at')->exists();

        return $this->reasonsFromSources($member, $profile, $details, $hasPhoto, $hasConsent);
    }

    /** Evaluate already-loaded current records without trusting the search projection. */
    public function reasonsFromSources(User $member, ?Profile $profile, ?MemberProfileDetails $details, bool $hasPhoto, bool $hasConsent): array
    {
        $reasons = [];
        try {
            $adult = $member->birth_date && CarbonImmutable::parse($member->birth_date)->startOfDay()->lte(CarbonImmutable::today('Asia/Karachi')->subYears(18));
        } catch (\Throwable) {
            $adult = false;
        }
        if (! $adult || ! $member->adult_declared_at) {
            $reasons[] = 'adult';
        }
        if (! ProfileCompletion::progress($member, $profile, $details)['complete']) {
            $reasons[] = 'profile';
        }
        if (! $member->hasVerifiedEmail()) {
            $reasons[] = 'email';
        }
        if (! $hasPhoto) {
            $reasons[] = 'photo';
        }
        if (! $hasConsent) {
            $reasons[] = 'consent';
        }
        if ($member->role !== Role::Member || $member->member_deactivated_at || $member->suspended_at) {
            $reasons[] = 'inactive';
        }
        if ($profile?->discovery_blocked_at) {
            $reasons[] = 'blocked';
        }
        if (data_get($details?->data, 'privacy.pause')) {
            $reasons[] = 'paused';
        }
        if (! $profile || ! $profile->visible) {
            $reasons[] = 'hidden';
        }

        return $reasons;
    }

    public function eligible(User $member): bool
    {
        return $this->reasons($member) === [];
    }

    /** Real viewer-to-member access stays closed until blocking and access controls exist. */
    public function canViewerAccess(User $viewer, User $member): bool
    {
        return false;
    }

    /** Phone verification is not yet available; fail closed until it exists. */
    public function eligibleForContactExchange(User $member): bool
    {
        return $this->contactExchangeReasons($member) === [];
    }

    public function contactExchangeReasons(User $member): array
    {
        $reasons = [];
        if (! DB::table('identity_verifications')->where('user_id', $member->id)->where('method', 'cnic')->where('status', 'approved')->exists()) {
            $reasons[] = 'approved_identity_document';
        }
        // No phone-ownership verification exists yet; never infer it from a stored number.
        $reasons[] = 'phone_verification_unavailable';

        return $reasons;
    }
}

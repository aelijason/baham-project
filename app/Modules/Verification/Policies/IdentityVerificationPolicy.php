<?php

namespace App\Modules\Verification\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Policies\AdminWorkspacePolicy;

final class IdentityVerificationPolicy
{
    public function submit(User $user): bool
    {
        $memberCanSubmit = $user->role === Role::Member && $user->hasVerifiedEmail() && ! $user->member_deactivated_at;
        if (app()->environment('staging') && config('identity.staging_verification_enabled')) {
            return config('identity.accounts_enabled') && config('mail.default') === 'smtp' && $memberCanSubmit;
        }
        if (app()->environment('local') && config('identity.local_verification_enabled')) {
            return $memberCanSubmit;
        }

        return config('identity.real_verification_enabled') && config('identity.data_lifecycle_ready')
            && config('identity.accounts_enabled') && config('mail.default') === 'smtp' && $memberCanSubmit;
    }

    public function review(User $user): bool
    {
        if (app()->environment('staging') && config('identity.staging_verification_enabled')) {
            return config('identity.accounts_enabled') && config('mail.default') === 'smtp'
                && $user->role === Role::Admin && $user->hasVerifiedEmail();
        }
        if (app()->environment('local') && config('identity.local_verification_enabled')) {
            return $user->role === Role::Admin && $user->hasVerifiedEmail();
        }

        return config('identity.real_verification_enabled') && config('identity.data_lifecycle_ready')
            && $user->role === Role::Admin && $user->hasVerifiedEmail()
            && app(AdminWorkspacePolicy::class)->access($user);
    }
}

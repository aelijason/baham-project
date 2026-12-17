<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;

class AdminWorkspacePolicy
{
    public function access(User $user): bool
    {
        $accountReady = config('identity.accounts_enabled') && config('mail.default') === 'smtp'
            && $user->role === Role::Admin && $user->hasVerifiedEmail();
        if (! $accountReady) {
            return false;
        }
        if (app()->environment(['local', 'testing'])) {
            return true;
        }

        return app()->environment('production')
            && config('identity.production_admin_review_enabled')
            && config('identity.data_lifecycle_ready');
    }

    public function viewMember(User $user, User $member): bool
    {
        return $this->access($user) && $member->role === Role::Member;
    }
}

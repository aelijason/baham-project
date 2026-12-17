<?php

namespace App\Modules\Profiles\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\Profile;

class ProfilePolicy
{
    public function manage(User $user, ?Profile $profile = null): bool
    {
        return ! $user->member_deactivated_at && $user->role === Role::Member && $user->hasVerifiedEmail()
            && ($profile === null || $profile->user_id === $user->id);
    }
}

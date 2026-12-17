<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\AccountAvailability;
use App\Modules\Identity\Enums\Role;

class MemberSettingsPolicy
{
    public function manage(User $user): bool
    {
        if ($user->member_deactivated_at) {
            return false;
        }

        return app(AccountAvailability::class)->enabled() && $user->role === Role::Member && $user->hasVerifiedEmail();
    }
}

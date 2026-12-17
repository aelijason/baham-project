<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\SyntheticPreview;

final class SyntheticDiscoveryPolicy
{
    public function view(User $user): bool
    {
        return SyntheticPreview::enabled() && SyntheticPreview::account($user)
            && $user->role === Role::Member && $user->hasVerifiedEmail();
    }
}

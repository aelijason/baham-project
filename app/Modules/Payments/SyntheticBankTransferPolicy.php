<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Discovery\SyntheticDiscoveryPolicy;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\SyntheticPreview;

final class SyntheticBankTransferPolicy
{
    public function issue(User $user): bool
    {
        return app()->environment('testing') && app(SyntheticDiscoveryPolicy::class)->view($user);
    }

    public function review(User $user): bool
    {
        return app()->environment('testing') && SyntheticPreview::enabled() && SyntheticPreview::account($user)
            && $user->role === Role::Admin && $user->hasVerifiedEmail();
    }
}

<?php

namespace App\Modules\Payments;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Verification\SyntheticPreview;

final class SyntheticPaymentMethodsPolicy
{
    public function access(?User $user, Role $role): bool
    {
        return $user !== null && SyntheticPreview::enabled() && SyntheticPreview::account($user)
            && $user->hasVerifiedEmail() && $user->role === $role;
    }
}

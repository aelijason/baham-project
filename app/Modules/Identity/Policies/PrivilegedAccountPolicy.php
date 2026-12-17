<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;

class PrivilegedAccountPolicy
{
    public function provision(?User $user): bool
    {
        // No approved provisioning workflow exists yet, including for existing admins.
        return false;
    }
}

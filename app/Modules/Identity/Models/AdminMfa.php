<?php

namespace App\Modules\Identity\Models;

class AdminMfa extends MemberSecurity
{
    protected $table = 'admin_mfa_settings';

    protected $hidden = ['secret', 'pending_secret', 'recovery_hashes', 'auth_version'];
}

<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class MemberSecurity extends Model
{
    protected $table = 'member_security_settings';

    protected $guarded = ['*'];

    protected $hidden = ['secret', 'pending_secret', 'recovery_hashes'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'pending_secret' => 'encrypted', 'recovery_hashes' => 'encrypted:array', 'pending_expires_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }
}

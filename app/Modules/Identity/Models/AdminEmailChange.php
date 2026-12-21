<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class AdminEmailChange extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['pending_email', 'token_hash'];

    protected function casts(): array
    {
        return ['pending_email' => 'encrypted', 'expires_at' => 'datetime'];
    }
}

<?php

namespace App\Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;

class SyntheticVerification extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['fixture_key'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }
}

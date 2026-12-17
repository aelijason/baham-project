<?php

namespace App\Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;

class MemberProfileDetails extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array'];
    }
}

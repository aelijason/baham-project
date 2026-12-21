<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class AdminPhoto extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['storage_key'];
}

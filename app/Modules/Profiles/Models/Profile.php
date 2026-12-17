<?php

namespace App\Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['visible' => 'boolean', 'completed_at' => 'datetime'];
    }
}

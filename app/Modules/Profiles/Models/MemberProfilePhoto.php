<?php

namespace App\Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;

class MemberProfilePhoto extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $hidden = ['storage_key', 'review_notes', 'reviewed_by'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'reviewed_at' => 'immutable_datetime'];
    }
}

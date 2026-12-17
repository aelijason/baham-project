<?php

namespace App\Modules\Discovery;

use Illuminate\Database\Eloquent\Model;

final class MemberSavedSearch extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['name', 'filters'];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'filters' => 'encrypted:array'];
    }
}

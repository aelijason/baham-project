<?php

namespace App\Modules\Identity\Enums;

enum Role: string
{
    case Member = 'member';
    case Agent = 'agent';
    case Admin = 'admin';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

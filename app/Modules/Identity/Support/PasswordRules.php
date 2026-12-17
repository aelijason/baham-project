<?php

namespace App\Modules\Identity\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

class PasswordRules
{
    public static function rules(): array
    {
        return [
            'required', 'string', 'confirmed', Password::min(12),
            function (string $attribute, mixed $value, Closure $fail): void {
                // bcrypt has a 72-byte input limit; reject instead of truncating.
                if (is_string($value) && strlen($value) > 72) {
                    $fail(__('identity.password_bytes'));
                }
            },
        ];
    }
}

<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Support\PasswordRules;
use Illuminate\Foundation\Http\FormRequest;

class MemberPasswordRequest extends FormRequest
{
    protected $errorBag = 'passwordUpdate';

    public function authorize(): bool
    {
        return $this->user()?->can('manage-member-settings') ?? false;
    }

    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'current_password'], 'password' => array_merge(PasswordRules::rules(), ['different:current_password'])];
    }
}

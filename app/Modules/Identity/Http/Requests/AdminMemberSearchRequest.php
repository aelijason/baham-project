<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminMemberSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-admin-workspace') ?? false;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'email_status' => ['nullable', Rule::in(['verified', 'pending'])],
            'profile_status' => ['nullable', Rule::in(['complete', 'draft'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}

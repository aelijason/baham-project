<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-member-settings') ?? false;
    }

    public function rules(): array
    {
        return ['password' => ['required', 'string'], 'confirm' => ['accepted']];
    }

    public function attributes(): array
    {
        return ['password' => __('settings.password'), 'confirm' => __('settings.confirm')];
    }
}

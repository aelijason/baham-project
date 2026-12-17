<?php

namespace App\Modules\Profiles\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('manage-profile');
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['display_name', 'gender', 'country', 'city', 'marital_status', 'education', 'occupation', 'languages'] as $field) {
            $rules[$field] = ['nullable', 'string', 'max:120'];
        }
        foreach (['preferred_gender', 'preferred_locations', 'preferred_education', 'preferred_marital_status', 'preferred_languages'] as $field) {
            $rules[$field] = ['nullable', 'string', 'max:255'];
        }
        $rules['bio'] = ['nullable', 'string', 'max:2000'];
        $rules['age_min'] = ['nullable', 'integer', 'min:18', 'max:150', 'required_with:age_max'];
        $rules['age_max'] = ['nullable', 'integer', 'min:18', 'max:150', 'required_with:age_min', 'gte:age_min'];
        $rules['visibility'] = ['required', Rule::in(['private', 'visible'])];

        return $rules;
    }

    public function attributes(): array
    {
        return collect(array_keys($this->rules()))->mapWithKeys(fn ($key) => [$key => __('profile.'.$key)])->all();
    }
}

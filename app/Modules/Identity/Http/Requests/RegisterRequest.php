<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Support\ContactPhone;
use App\Modules\Identity\Support\PasswordRules;
use App\Modules\Identity\Support\RegistrationOptions;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use libphonenumber\PhoneNumberUtil;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
        if (is_string($this->input('contact_phone'))) {
            $this->merge(['contact_phone' => trim($this->input('contact_phone'))]);
        }
        if (is_string($this->input('phone_country'))) {
            $this->merge(['phone_country' => strtoupper($this->input('phone_country'))]);
        }
    }

    public function rules(): array
    {
        return [
            'profile_created_for' => ['required', 'string', Rule::in(RegistrationOptions::PROFILE_FOR)],
            'candidate_role' => ['required', 'string', Rule::in(RegistrationOptions::CANDIDATE_ROLES)],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users')],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::today('Asia/Karachi')->subYears(18)->toDateString()],
            'phone_country' => ['nullable', 'string', Rule::in(PhoneNumberUtil::getInstance()->getSupportedRegions())],
            'contact_phone' => ['bail', 'nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                $country = $this->input('phone_country', 'PK');
                if (! is_string($country) || ContactPhone::normalize($value, $country ?: 'PK') === null) {
                    $fail(__('account.phone_invalid'));
                }
            }],
            'adult_declaration' => ['accepted'],
            'registration_notices' => ['accepted'],
            'password' => PasswordRules::rules(),
        ];
    }

    public function messages(): array
    {
        return [
            'birth_date.before_or_equal' => __('identity.age_error'),
            'email.regex' => __('identity.synthetic_email'),
        ];
    }
}

@extends('identity.auth.layout')
@section('title', __('account.create_free_account').' — Baham')
@section('account-title', __('account.create_free_account'))
@section('account-intro', __('account.registration_subtitle'))
@section('form')
<form method="POST" action="{{ route('register') }}" class="account-form registration-form" data-account-form data-registration-form>
    @csrf
    <div class="registration-step" aria-label="{{ __('account.single_step') }}">
        <div><span>{{ __('account.create_account_step') }}</span><span aria-hidden="true">100%</span></div>
        <div class="registration-step-track" aria-hidden="true"><span></span></div>
    </div>

    <fieldset class="registration-choice-field" aria-describedby="profile_created_for-error">
        <legend>{{ __('account.profile_created_for') }} <span class="required-mark" aria-hidden="true">*</span></legend>
        <div class="registration-choices">
            @foreach(\App\Modules\Identity\Support\RegistrationOptions::PROFILE_FOR as $choice)
                <label class="registration-choice">
                    <input type="radio" name="profile_created_for" value="{{ $choice }}" required @checked(old('profile_created_for', 'myself') === $choice) @error('profile_created_for') aria-invalid="true" @enderror>
                    <span class="registration-choice-content"><x-registration-icon :name="in_array($choice, ['daughter', 'sister']) ? 'bride' : ($choice === 'myself' ? 'person' : 'family')" /><span>{{ __('account.for_'.$choice) }}</span><x-registration-icon name="check" class="registration-choice-check" /></span>
                </label>
            @endforeach
        </div>
        <p class="field-error" id="profile_created_for-error">@error('profile_created_for'){{ $message }}@enderror</p>
    </fieldset>

    <fieldset class="registration-choice-field" aria-describedby="candidate_role-error">
        <legend>{{ __('account.candidate_is') }} <span class="required-mark" aria-hidden="true">*</span></legend>
        <div class="registration-choices registration-choices--two">
            @foreach(\App\Modules\Identity\Support\RegistrationOptions::CANDIDATE_ROLES as $choice)
                <label class="registration-choice">
                    <input type="radio" name="candidate_role" value="{{ $choice }}" required @checked(old('candidate_role') === $choice) @error('candidate_role') aria-invalid="true" @enderror>
                    <span class="registration-choice-content"><x-registration-icon :name="$choice" /><span>{{ __('account.'.$choice) }}</span><x-registration-icon name="check" class="registration-choice-check" /></span>
                </label>
            @endforeach
        </div>
        <p class="field-error" id="candidate_role-error">@error('candidate_role'){{ $message }}@enderror</p>
    </fieldset>

    <x-registration-field name="name" :label="__('account.candidate_name')" icon="person" autocomplete="name" :placeholder="__('account.name_placeholder')" maxlength="100" />
    <div class="registration-field-row">
        <x-registration-field name="birth_date" :label="__('account.candidate_birth_date')" type="date" icon="calendar" />
        <x-registration-field name="email" :label="__('identity.email')" type="email" icon="mail" autocomplete="email" :placeholder="__('account.email_placeholder')" />
    </div>
    <p class="registration-account-help">{{ __('account.manager_email_help') }}</p>

    <div class="registration-field registration-phone-field">
        <label for="contact_phone">{{ __('account.mobile_number') }} <span class="registration-optional">{{ __('account.optional_now') }}</span></label>
        <input id="phone_country" name="phone_country" type="hidden" value="{{ old('phone_country', 'PK') }}">
        <div class="registration-phone-wrap" dir="ltr">
            <input id="contact_phone" name="contact_phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="40" value="{{ old('contact_phone') }}" placeholder="+92 300 1234567" data-registration-phone data-invalid-message="{{ __('account.phone_invalid') }}" aria-describedby="contact_phone-error phone_country-error" @error('contact_phone') aria-invalid="true" @enderror>
        </div>
        <p id="contact_phone-error" class="field-error" aria-live="polite">@error('contact_phone'){{ $message }}@enderror</p>
        <p id="phone_country-error" class="field-error">@error('phone_country'){{ $message }}@enderror</p>
    </div>

    <div class="registration-field-row">
        <x-registration-field name="password" :label="__('identity.password')" type="password" icon="lock" autocomplete="new-password" :placeholder="__('account.password_placeholder')" />
        <x-registration-field name="password_confirmation" :label="__('identity.password_confirmation')" type="password" icon="lock" autocomplete="new-password" :placeholder="__('account.confirm_placeholder')" />
    </div>
    <p class="field-help" id="password-help">{{ __('identity.password_hint') }}</p>

    <div class="registration-check-field"><input id="adult_declaration" name="adult_declaration" type="checkbox" value="1" required @checked(old('adult_declaration')) aria-describedby="adult-error"><label for="adult_declaration">{{ __('account.adult_candidate_declaration') }}</label></div>
    <p id="adult-error" class="field-error">@error('adult_declaration'){{ $message }}@enderror</p>
    <div class="registration-check-field"><input id="registration_notices" name="registration_notices" type="checkbox" value="1" required @checked(old('registration_notices')) aria-describedby="registration-notices-error registration-notices-help"><label for="registration_notices">{{ __('account.notices_start') }} <a href="{{ route('terms') }}" target="_blank" rel="noopener">{{ __('account.terms_conditions') }}</a> {{ __('account.and') }} <a href="{{ route('privacy') }}" target="_blank" rel="noopener">{{ __('account.privacy_notice') }}</a>. <span class="required-mark" aria-hidden="true">*</span></label></div>
    <p id="registration-notices-help" class="registration-policy-help">{{ __('identity.legal_note') }}</p>
    <p id="registration-notices-error" class="field-error">@error('registration_notices'){{ $message }}@enderror</p>

    <button class="button registration-submit baham-interactive" type="submit" data-loading-label="Creating account..." data-loading-label-ur="اکاؤنٹ بنایا جا رہا ہے"><span>{{ __('account.create_free_account_button') }}</span><x-registration-icon name="arrow" /></button>
</form>
<p class="auth-followup registration-followup">{{ __('account.have_account') }} <a href="{{ route('login') }}">{{ __('identity.login_button') }}</a></p>
@endsection

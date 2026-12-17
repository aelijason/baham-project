@extends('identity.auth.layout')
@section('title', __('identity.verify_title').' — Baham')
@section('account-title', session('registration_created') ? __('account.registration_success') : __('otp.heading'))
@section('account-intro', session('registration_created') ? __('account.registration_success_description') : ($challenge ? __('otp.intro') : __('otp.needs_code')))
@section('account-emblem')
@if(session('registration_created'))
<div class="account-emblem account-emblem--success" aria-hidden="true"><x-registration-icon name="shield" /></div>
@endif
@unless(session('registration_created'))
<ol class="otp-progress" aria-label="{{ __('otp.progress') }}">
    <li class="is-complete"><span aria-hidden="true">✓</span>{{ __('otp.account_step') }}</li>
    <li aria-current="step"><span aria-hidden="true">2</span>{{ __('otp.verify_step') }}</li>
    <li><span aria-hidden="true">3</span>{{ __('otp.profile_step') }}</li>
</ol>
@endunless
@endsection
@section('form')
    <div class="account-feedback"><x-registration-icon name="mail" /><div><strong @class(['account-email' => session('status') !== __('otp.sent')]) dir="ltr">{{ auth()->user()->email }}</strong></div></div>
@if(session('registration_created'))
    <a class="button recovery-primary" href="{{ route('verification.notice') }}"><x-registration-icon name="shield" />{{ __('identity.verify_button') }}<x-registration-icon name="arrow" /></a>
@else
<form method="POST" action="{{ route('verification.check') }}" class="account-form registration-form recovery-form otp-form" data-account-form data-otp-form>
    @csrf
    <label class="sr-only" for="verification-code">{{ __('otp.code') }}</label>
    <input id="verification-code" class="otp-full-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" minlength="6" pattern="[0-9]{6}" required dir="ltr" aria-describedby="otp-help code-error" @error('code') aria-invalid="true" @enderror>
    <div class="otp-digits" data-otp-digits dir="ltr" hidden>
        @for($digit = 1; $digit <= 6; $digit++)
            <input type="text" inputmode="numeric" autocomplete="{{ $digit === 1 ? 'one-time-code' : 'off' }}" maxlength="6" data-otp-digit aria-label="{{ __('otp.digit', ['number' => $digit]) }}" aria-describedby="code-error" @error('code') aria-invalid="true" @enderror>
        @endfor
    </div>
    <p class="field-error" id="code-error">@error('code'){{ $message }}@enderror</p>
    <p class="otp-help" id="otp-help">{{ __('otp.expiry', ['minutes' => config('identity.otp.expire_minutes')]) }} @unless(config('identity.accounts_enabled') && config('mail.default') === 'smtp'){{ __('otp.prepared') }}@endunless</p>
    <button class="button registration-submit baham-interactive" type="submit"><x-registration-icon name="shield" /><span>{{ __('otp.verify') }}</span><x-registration-icon name="arrow" /></button>
</form>
@endif
<div class="otp-actions">
<span class="otp-resend-prompt">{{ __('otp.didnt_receive') }}</span>
<form method="POST" action="{{ route('verification.send') }}" class="otp-resend-form" data-account-form>
    @csrf
    <button class="otp-resend-link baham-interactive" type="submit" data-otp-resend data-resend-seconds="{{ $challenge ? max(0, (int) ceil(now()->diffInSeconds(\Carbon\CarbonImmutable::parse($challenge->resend_available_at), false))) : 0 }}"><span>{{ __('otp.resend_otp') }}</span><span data-otp-countdown data-label="{{ __('otp.wait_short', ['seconds' => ':seconds']) }}" aria-live="off"></span></button>
</form>
<details class="otp-change" @if($errors->hasAny(['email', 'current_password'])) open @endif>
    <summary>{{ __('otp.change_email') }}</summary>
    <p>{{ __('otp.change_help') }}</p>
    <form method="POST" action="{{ route('verification.email') }}" class="account-form registration-form recovery-form" data-account-form>
        @csrf
        <x-registration-field name="email" :label="__('identity.email')" type="email" icon="mail" autocomplete="email" :value="auth()->user()->email" />
        <x-registration-field name="current_password" :label="__('otp.current_password')" type="password" icon="lock" autocomplete="current-password" :password-minimum="false" />
        <button type="submit" class="button recovery-outline baham-interactive">{{ __('otp.change_submit') }}</button>
    </form>
</details>
</div>
<div class="account-security-note otp-security-note"><x-registration-icon name="shield-lock" /><div><strong>{{ __('otp.privacy') }}</strong><p>{{ __('otp.privacy_help') }}</p></div></div>
<form method="POST" action="{{ route('logout') }}" class="recovery-back">
    @csrf
    <button class="text-button baham-interactive" type="submit"><x-registration-icon name="back" />{{ __('identity.logout') }}</button>
</form>
@endsection

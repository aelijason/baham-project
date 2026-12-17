@extends('identity.auth.layout')
@section('title', __('account.login_heading').' — Baham')
@section('account-title', session('password_reset_complete') ? __('account.password_success') : __('account.login_heading'))
@section('account-intro', session('password_reset_complete') ? __('account.password_success_description') : __('account.login_description'))
@section('account-emblem')
@if(session('password_reset_complete'))<div class="account-emblem account-emblem--success" aria-hidden="true"><x-registration-icon name="shield" /></div>@endif
@endsection
@section('form')
@if(session('password_reset_complete'))
    <div class="recovery-actions">
        <a class="button recovery-primary" href="{{ route('login') }}">{{ __('identity.login_button') }}<x-registration-icon name="arrow" /></a>
        <a class="button recovery-outline" href="{{ route('register') }}">{{ __('account.create_your_profile') }}</a>
    </div>
@else
<form method="POST" action="{{ route('login') }}" class="account-form registration-form login-form" data-account-form>
    @csrf
    <x-registration-field name="email" :label="__('identity.email')" type="email" icon="mail" autocomplete="username" :placeholder="__('account.email_placeholder')" />
    <x-registration-field name="password" :label="__('identity.password')" type="password" icon="lock" autocomplete="current-password" :password-minimum="false" :placeholder="__('account.login_password_placeholder')" />
    <div class="auth-login-options"><label class="auth-remember"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> {{ __('account.remember') }}</label><a class="text-link" href="{{ route('password.request') }}">{{ __('identity.forgot_link') }}</a></div>
    <button class="button registration-submit baham-interactive" type="submit" data-loading-label="Signing in..." data-loading-label-ur="سائن اِن ہو رہا ہے"><span>{{ __('identity.login_button') }}</span><x-registration-icon name="arrow" /></button>
</form>
<p class="auth-followup registration-followup login-followup">{{ __('account.need_account') }} <a href="{{ route('register') }}">{{ __('account.create_your_profile') }}</a></p>
@endif
@endsection

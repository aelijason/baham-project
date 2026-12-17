@extends('identity.auth.layout')
@section('title', __('identity.reset_title').' — Baham')
@section('account-title', __('account.reset_heading'))
@section('account-intro', __('account.reset_description'))
@section('account-emblem')
<div class="account-emblem" aria-hidden="true"><x-registration-icon name="lock" /></div>
@endsection
@section('form')
<form method="POST" action="{{ route('password.update') }}" class="account-form registration-form recovery-form" data-account-form>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-registration-field name="email" :label="__('identity.email')" type="email" icon="mail" autocomplete="email" :value="$email" :placeholder="__('account.email_placeholder')" />
    <x-registration-field name="password" :label="__('account.new_password')" type="password" icon="lock" autocomplete="new-password" :placeholder="__('account.password_placeholder')" />
    <x-registration-field name="password_confirmation" :label="__('identity.password_confirmation')" type="password" icon="lock" autocomplete="new-password" :placeholder="__('account.confirm_placeholder')" />
    <div class="account-security-note" id="password-help"><x-registration-icon name="shield" /><p>{{ __('identity.password_hint') }}</p></div>
    <button class="button registration-submit baham-interactive" type="submit"><x-registration-icon name="refresh" /><span>{{ __('identity.reset_button') }}</span></button>
</form>
<p class="recovery-back"><a href="{{ route('login') }}"><x-registration-icon name="back" />{{ __('account.back_to_login') }}</a></p>
@endsection

@extends('identity.auth.layout')
@section('title', __('identity.forgot_title').' — Baham')
@section('account-title', __('account.forgot_heading'))
@section('account-intro', __('account.forgot_description'))
@section('account-emblem')
<div class="account-emblem" aria-hidden="true"><x-registration-icon name="key" /></div>
@endsection
@section('form')
<form method="POST" action="{{ route('password.email') }}" class="account-form registration-form recovery-form" data-account-form>
    @csrf
    <x-registration-field name="email" :label="__('identity.email')" type="email" icon="mail" autocomplete="email" :placeholder="__('account.email_placeholder')" />
    <button class="button registration-submit baham-interactive" type="submit"><x-registration-icon name="send" /><span>{{ __('identity.send_reset') }}</span></button>
</form>
<p class="recovery-back"><a href="{{ route('login') }}"><x-registration-icon name="back" />{{ __('account.back_to_login') }}</a></p>
@endsection

@extends('identity.auth.layout')
@section('title', 'Administrator verification — Baham')
@section('account-title', 'Verify your sign-in')
@section('account-intro', 'Enter an authenticator code or an unused recovery code.')
@section('form')
<form method="POST" action="{{ route('admin.mfa.verify') }}" class="account-form">@csrf
    <label for="admin-mfa-code">Authenticator or recovery code</label>
    <input id="admin-mfa-code" name="mfa_code" autocomplete="one-time-code" autocapitalize="none" maxlength="40" required autofocus>
    <x-button type="submit">Verify and sign in</x-button>
</form>
<a href="{{ route('login') }}">Back to login</a>
@endsection

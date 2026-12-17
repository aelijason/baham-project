@extends('identity.auth.layout')
@section('title', ($mode === 'reactivate' ? __('Reactivate Account') : __('Two-factor authentication')).' — Baham')
@section('account-title', $mode === 'reactivate' ? __('Welcome back to Baham') : ($mode === 'challenge' ? __('Verify your sign-in') : __('Two-factor authentication')))
@section('account-intro', $mode === 'reactivate' ? __('Your account is deactivated. Choose when you are ready to return.') : __('Keep your account protected with an authenticator app.'))
@section('form')
@if($mode === 'challenge')
<form method="POST" action="{{ route('mfa.verify') }}" class="account-form">@csrf
<label for="mfa-code">{{ __('Authenticator or recovery code') }}</label><input id="mfa-code" name="mfa_code" type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="40" required autofocus>
<p>{{ __('Enter the six-digit code from your authenticator app, or one of your unused recovery codes.') }}</p><button class="button registration-submit baham-interactive" type="submit">{{ __('Verify and sign in') }}</button></form><a href="{{ route('login') }}">{{ __('Back to Login') }}</a>
@elseif($mode === 'reactivate')
<div class="notice">{{ __('Reactivating restores access to your workspace. Your profile will remain private.') }}</div><form method="POST" action="{{ route('member.restore') }}" class="account-form">@csrf<label class="profile-check"><input name="confirm" type="checkbox" value="1" required>{{ __('I am ready to reactivate my account.') }}</label><button class="button registration-submit baham-interactive" type="submit">{{ __('Reactivate Account') }}</button></form><a href="{{ route('home') }}">{{ __('Visit Website') }}</a>
@else
@if(session('recovery_codes'))
<div class="profile-security-card" role="status"><h2>{{ __('Save your recovery codes') }}</h2><p>{{ __('These codes are shown once. Store them somewhere safe outside this account. Each code can be used once when you cannot access your authenticator app.') }}</p><ul class="mfa-recovery-codes">@foreach(decrypt(session('recovery_codes')) as $code)<li><code>{{ $code }}</code></li>@endforeach</ul></div>
@endif
@if($security?->confirmed_at)
<div class="notice">{{ __('Two-factor authentication is enabled.') }} {{ count($security->recovery_hashes ?? []) }} {{ __('recovery codes remaining.') }}</div>
<form method="POST" action="{{ route('member.security.change') }}" class="account-form">@csrf
<label for="mfa-current-password">{{ __('Current password') }}</label><input id="mfa-current-password" type="password" name="current_password" autocomplete="current-password" required>
<label for="mfa-management-code">{{ __('Authenticator or recovery code') }}</label><input id="mfa-management-code" type="text" name="mfa_code" autocomplete="one-time-code" maxlength="40" required>
<button class="button registration-submit baham-interactive" name="action" value="rotate" type="submit">{{ __('Generate new recovery codes') }}</button><button class="button recovery-outline baham-interactive" name="action" value="disable" type="submit">{{ __('Disable two-factor authentication') }}</button><p>{{ __('Changing these settings signs out your other sessions. Generating new recovery codes replaces all previous codes.') }}</p></form>
@else
@if($qr)
<div class="mfa-enrollment"><p>{{ __('Scan this QR code with your authenticator app. You can also enter the setup key manually. Never share this key or your sign-in codes.') }}</p><img src="{{ $qr }}" width="224" height="224" alt="{{ __('Authenticator setup QR code') }}"><label for="mfa-setup-key">{{ __('Setup key') }}</label><input id="mfa-setup-key" readonly value="{{ $security->pending_secret }}" autocomplete="off"><p>{{ __('Setup expires after 10 minutes. Two-factor authentication stays off until you confirm a code.') }}</p></div>
<form method="POST" action="{{ route('member.security.confirm') }}" class="account-form">@csrf<label for="mfa-setup-code">{{ __('Six-digit authenticator code') }}</label><input id="mfa-setup-code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" name="mfa_code" autocomplete="one-time-code" required><button class="button registration-submit baham-interactive" type="submit">{{ __('Confirm and enable') }}</button></form>
@endif
<form method="POST" action="{{ route('member.security.start') }}" class="account-form">@csrf<label for="mfa-start-password">{{ __('Current password') }}</label><input id="mfa-start-password" name="current_password" type="password" autocomplete="current-password" required><button class="button recovery-outline baham-interactive" type="submit">{{ $qr ? __('Restart setup') : __('Set up authenticator app') }}</button></form>
@endif
<a href="{{ route('profile.edit') }}#profile-section-security">{{ __('Back to Account Security') }}</a>
@endif
@endsection

<div class="profile-security-grid">
<section class="profile-security-card">
@if(($securitySection ?? 'all') !== 'management')
<h3>{{ __('Two-factor authentication') }}</h3><p>{{ __('Protect your account with an authenticator app and recovery codes.') }}</p><a class="profile-save-draft" href="{{ route('member.security') }}">{{ __('Manage two-factor authentication') }}</a>
@endif
@if(($securitySection ?? 'all') !== 'security')
<h3>{{ __('Download personal data') }}</h3><form method="POST" action="{{ route('profile.export') }}">@csrf<label for="profile-export-password">{{ __('Current password') }}</label><input id="profile-export-password" type="password" name="current_password" required autocomplete="current-password"><button class="profile-save-draft baham-interactive" type="submit"><x-profile-icon name="download" />{{ __('Download personal data') }}</button></form>
<h3>{{ __('Deactivate account') }}</h3><p>{{ __('Take a break. Your profile will be hidden. Sign in and explicitly reactivate your account when you return.') }}</p><details><summary>{{ __('Deactivate account') }}</summary><form method="POST" action="{{ route('member.deactivate') }}">@csrf<label for="profile-deactivate-password">{{ __('Current password') }}</label><input id="profile-deactivate-password" type="password" name="current_password" autocomplete="current-password" required><label class="profile-check"><input type="checkbox" name="confirm" value="1" required>{{ __('I want to deactivate my account.') }}</label><button class="profile-save-draft baham-interactive" type="submit">{{ __('Confirm deactivation') }}</button></form></details>
@endif
</section>
</div>
@if(($securitySection ?? 'all') !== 'management')
<section class="profile-security-card account-session-card"><h3>{{ __('Active sessions') }}</h3>
@if(config('session.driver') !== 'database')<p>{{ __('Session listing is available when database sessions are enabled.') }}</p>@else
@forelse($editorSessions as $session)<article class="profile-session"><p>{{ \Illuminate\Support\Str::limit($session->user_agent ?: __('Browser session'),160) }}</p><small>{{ \Carbon\CarbonImmutable::createFromTimestampUTC($session->last_activity)->setTimezone(in_array($editorValues['security']['timezone'] ?? '', \DateTimeZone::listIdentifiers(), true) ? $editorValues['security']['timezone'] : 'Asia/Karachi')->format('d M Y H:i T') }}</small>@if(hash_equals(request()->session()->getId(),$session->id))<strong>{{ __('This session') }}</strong>@else<form method="POST" action="{{ route('profile.sessions.revoke', \App\Modules\Profiles\Http\ProfileAccountController::sessionReference(auth()->id(), $session->id)) }}">@csrf<label>{{ __('Current password') }}<input type="password" name="current_password" required autocomplete="current-password"></label><button type="submit" class="profile-save-draft baham-interactive">{{ __('Revoke session') }}</button></form>@endif</article>@empty<p>{{ __('No other active sessions.') }}</p>@endforelse
<form method="POST" action="{{ route('profile.sessions.revoke-others') }}">@csrf<label for="revoke-other-sessions-password">{{ __('settings.revoke_others_password') }}</label><input id="revoke-other-sessions-password" type="password" name="current_password" required autocomplete="current-password"><button type="submit" class="profile-save-draft baham-interactive">{{ __('settings.revoke_others') }}</button></form>
@endif</section>
@endif

<section class="settings-panel" id="account-security">
    <div class="settings-panel-heading"><span class="settings-card-icon"><x-profile-icon name="monitor" /></span><div><h2>{{ __('Active sessions') }}</h2><p>{{ __('settings.sessions_description') }}</p></div></div>
    @if(config('session.driver') !== 'database')
        <p>{{ __('Session listing is available when database sessions are enabled.') }}</p>
    @else
        @forelse($editorSessions as $session)
            @php
                $agent = strtolower($session->user_agent ?? '');
                $device = match (true) { str_contains($agent, 'android') => 'Android', str_contains($agent, 'iphone'), str_contains($agent, 'ipad') => 'iOS', str_contains($agent, 'windows') => 'Windows', str_contains($agent, 'macintosh') => 'macOS', str_contains($agent, 'linux') => 'Linux', default => __('Browser session') };
                $browser = str_contains($agent, 'edg/') ? 'Edge' : (str_contains($agent, 'firefox/') ? 'Firefox' : (str_contains($agent, 'chrome/') ? 'Chrome' : (str_contains($agent, 'safari/') ? 'Safari' : '')));
                $zone = $editorValues['security']['timezone'] ?? 'Asia/Karachi';
                if (!in_array($zone, \DateTimeZone::listIdentifiers(), true)) $zone = 'Asia/Karachi';
            @endphp
            <article class="settings-session"><x-profile-icon name="monitor" /><div><strong>{{ $device }}{{ $browser ? ' · '.$browser : '' }}</strong><p>{{ \Carbon\CarbonImmutable::createFromTimestampUTC($session->last_activity)->setTimezone($zone)->format('d M Y H:i T') }}</p></div>
                @if(hash_equals(request()->session()->getId(), $session->id))
                    <span class="settings-badge">{{ __('This session') }}</span>
                @else
                    <form method="POST" action="{{ route('profile.sessions.revoke', \App\Modules\Profiles\Http\ProfileAccountController::sessionReference(auth()->id(), $session->id)) }}">@csrf<label>{{ __('Current password') }}<input type="password" name="current_password" required autocomplete="current-password"></label><button type="submit" class="settings-action baham-interactive">{{ __('Revoke session') }}</button></form>
                @endif
            </article>
        @empty
            <p>{{ __('No other active sessions.') }}</p>
        @endforelse
        @if($editorSessions->contains(fn ($item) => !hash_equals(request()->session()->getId(), $item->id)))
            <form class="settings-bulk-sessions" method="POST" action="{{ route('profile.sessions.revoke-others') }}">@csrf<label for="revoke-other-sessions-password">{{ __('settings.revoke_others_password') }}</label><input id="revoke-other-sessions-password" type="password" name="current_password" required autocomplete="current-password"><button type="submit" class="settings-action baham-interactive">{{ __('settings.revoke_others') }}</button></form>
        @else
            <p>{{ __('settings.no_other_sessions') }}</p>
        @endif
    @endif
</section>

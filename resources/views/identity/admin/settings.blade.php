@extends('layouts.app')
@section('title', 'Account settings — Baham')
@section('content')
<x-admin-shell title="Account settings" description="Manage your administrator account and security.">
    <nav class="admin-settings-nav" aria-label="Account settings sections">
        @foreach(['personal' => ['Personal information', 'admin.settings'], 'security' => ['Security', 'admin.settings.security'], 'sessions' => ['Active sessions', 'admin.settings.sessions.view'], 'notifications' => ['Notification preferences', 'admin.settings.notifications'], 'activity' => ['Activity history', 'admin.settings.activity'], 'preferences' => ['Dashboard preferences', 'admin.settings.preferences']] as $key => [$label, $route])
            <a href="{{ route($route) }}" @if($section === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if(session('status'))<div class="admin-settings-feedback" role="status">{{ session('status') }}</div>@endif
    @if(session('email_delivery_error'))<div class="admin-settings-errors" role="alert">{{ session('email_delivery_error') }}</div>@endif
    @if($errors->any())<div class="admin-settings-errors" role="alert"><strong>Please check your details.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($section === 'personal')
        <div class="admin-account-settings">
            <section class="member-card" aria-labelledby="admin-photo-title">
                <h2 id="admin-photo-title">Profile photograph</h2>
                <p class="admin-muted">JPEG, PNG or WebP up to 2 MB. A 400 × 400 pixel image is recommended.</p>
                <div class="admin-photo-avatar" data-admin-photo-current>
                    @if(auth()->user()->adminPhoto)<img src="{{ route('admin.photo.show') }}" alt="Your current profile photograph">@else<span aria-label="No profile photograph">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>@endif
                </div>
                <img class="admin-photo-avatar" data-admin-photo-preview alt="Selected photograph preview" hidden>
                <form method="POST" action="{{ route('admin.photo.store') }}" enctype="multipart/form-data" class="admin-account-form" data-admin-photo-form>@csrf
                    <label for="admin-photo-file">Choose photograph</label><input id="admin-photo-file" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required>
                    <x-button type="submit">{{ auth()->user()->adminPhoto ? 'Replace photograph' : 'Upload photograph' }}</x-button>
                </form>
                @if(auth()->user()->adminPhoto)<details><summary>Remove photograph</summary><form method="POST" action="{{ route('admin.photo.destroy') }}" class="admin-account-form">@csrf @method('DELETE')
                    <label class="admin-settings-confirm"><input type="checkbox" name="confirm" value="1" required> Confirm removal</label>
                    <x-button type="submit" variant="danger">Remove photograph</x-button>
                </form></details>@endif
            </section>
            <section class="member-card" aria-labelledby="admin-personal-title">
                <h2 id="admin-personal-title">Personal information</h2>
                <p class="admin-muted">Update the name shown on your administrator account.</p>
                <form method="POST" action="{{ route('admin.settings.personal') }}" class="admin-account-form">@csrf @method('PUT')
                    <label for="admin-name">Full name</label><input id="admin-name" name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="120" required autocomplete="name">
                    <label for="admin-name-password">Current password</label><input id="admin-name-password" type="password" name="current_password" required autocomplete="current-password">
                    <x-button type="submit">Save changes</x-button>
                </form>
            </section>
            <section class="member-card" aria-labelledby="admin-account-title">
                <h2 id="admin-account-title">Account details</h2>
                <dl class="admin-details"><div><dt>Administrator ID</dt><dd>{{ auth()->id() }}</dd></div><div><dt>Email</dt><dd dir="ltr">{{ auth()->user()->email }}</dd></div><div><dt>Role</dt><dd>Administrator</dd></div><div><dt>Email verification</dt><dd>{{ auth()->user()->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</dd></div><div><dt>Account created</dt><dd>{{ auth()->user()->created_at ? \App\Modules\Identity\Support\AdminDate::format(auth()->user()->created_at, false) : 'Unavailable' }}</dd></div></dl>
                @unless($sessionsAvailable)<p class="admin-muted">Session management is unavailable with the current session storage.</p>@endunless
            </section>
            <section class="member-card" aria-labelledby="admin-phone-title">
                <h2 id="admin-phone-title">Phone number</h2>
                <p class="admin-muted">Use international format, including the country code. Phone verification is not available.</p>
                <form method="POST" action="{{ route('admin.settings.phone') }}" class="admin-account-form">@csrf @method('PUT')
                    <label for="admin-phone">Phone number</label><input id="admin-phone" type="tel" name="contact_phone" value="{{ old('contact_phone', auth()->user()->contact_phone) }}" maxlength="40" autocomplete="tel" placeholder="+92 300 1234567">
                    <label for="admin-phone-password">Current password</label><input id="admin-phone-password" type="password" name="current_password" autocomplete="current-password" required>
                    <x-button type="submit">Save phone number</x-button>
                </form>
            </section>
            <section class="member-card" aria-labelledby="admin-email-title">
                <h2 id="admin-email-title">Email address</h2>
                <p>Current: <strong dir="ltr">{{ auth()->user()->email }}</strong> — {{ auth()->user()->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</p>
                @if($pendingEmailChange)<p>Pending verification: <strong dir="ltr">{{ $pendingEmailChange->pending_email }}</strong>@if(! $pendingEmailChange->expires_at->isFuture()) (link expired) @endif</p>@endif
                <p class="admin-muted">Your current address stays active until you verify the new one. Submitting again sends a new link and invalidates the previous one.</p>
                <form method="POST" action="{{ route('admin.email.request') }}" class="admin-account-form">@csrf
                    <label for="admin-new-email">New email address</label><input id="admin-new-email" type="email" name="email" value="{{ old('email', $pendingEmailChange?->pending_email) }}" maxlength="254" required autocomplete="email">
                    <label for="admin-email-password">Current password</label><input id="admin-email-password" type="password" name="current_password" autocomplete="current-password" required>
                    @if($emailMfaEnabled)<label for="admin-email-mfa">Authenticator or unused recovery code</label><input id="admin-email-mfa" name="mfa_code" maxlength="40" autocomplete="one-time-code" required>@endif
                    <x-button type="submit">{{ $pendingEmailChange ? 'Send new verification link' : 'Request email change' }}</x-button>
                </form>
                @if($pendingEmailChange)
                    <details><summary>Cancel pending change</summary><form method="POST" action="{{ route('admin.email.cancel') }}" class="admin-account-form">@csrf
                        <label for="admin-email-cancel-password">Current password</label><input id="admin-email-cancel-password" type="password" name="current_password" autocomplete="current-password" required>
                        @if($emailMfaEnabled)<label for="admin-email-cancel-mfa">Authenticator or unused recovery code</label><input id="admin-email-cancel-mfa" name="mfa_code" maxlength="40" autocomplete="one-time-code" required>@endif
                        <x-button type="submit" variant="secondary">Cancel email change</x-button>
                    </form></details>
                @endif
            </section>
        </div>
    @elseif($section === 'security')
        @if(session('recovery_codes'))<section class="member-card" role="status"><h2>Save your recovery codes</h2><p>These codes are shown once. Store them securely; each can be used once.</p><ul>@foreach(decrypt(session('recovery_codes')) as $code)<li><code>{{ $code }}</code></li>@endforeach</ul></section>@endif
        <div class="admin-account-settings">
            <section class="member-card" aria-labelledby="admin-password-title">
                <h2 id="admin-password-title">Change password</h2><p class="admin-muted">Use at least 12 characters and confirm your current password.</p>
                <form method="POST" action="{{ route('admin.settings.password') }}" class="admin-account-form">@csrf @method('PUT')
                    <label for="admin-current-password">Current password</label><input id="admin-current-password" type="password" name="current_password" autocomplete="current-password" required>
                    <label for="admin-new-password">New password</label><input id="admin-new-password" type="password" name="password" autocomplete="new-password" minlength="12" required>
                    <label for="admin-confirm-password">Confirm new password</label><input id="admin-confirm-password" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                    <x-button type="submit">Update password</x-button>
                </form>
            </section>
            <section class="member-card" aria-labelledby="admin-mfa-title">
                <h2 id="admin-mfa-title">Two-factor authentication</h2>
                @if($adminMfa?->confirmed_at)
                    <p>Enabled. {{ count($adminMfa->recovery_hashes ?? []) }} recovery codes remain.</p>
                    <form method="POST" action="{{ route('admin.mfa.regenerate') }}" class="admin-account-form">@csrf
                        <label for="admin-mfa-rotate-password">Current password</label><input id="admin-mfa-rotate-password" type="password" name="current_password" autocomplete="current-password" required>
                        <label for="admin-mfa-rotate-code">Authenticator or unused recovery code</label><input id="admin-mfa-rotate-code" name="mfa_code" autocomplete="one-time-code" maxlength="40" required>
                        <x-button type="submit" variant="secondary">Generate new recovery codes</x-button>
                    </form>
                @else
                    @if($mfaQr)
                        <p>Scan the QR code or enter the setup key. Never share this key.</p><img src="{{ $mfaQr }}" width="224" height="224" alt="Authenticator setup QR code">
                        <p>Setup key: <code>{{ $adminMfa->pending_secret }}</code></p>
                        <form method="POST" action="{{ route('admin.mfa.confirm') }}" class="admin-account-form">@csrf
                            <label for="admin-mfa-confirm">Six-digit authenticator code</label><input id="admin-mfa-confirm" name="mfa_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                            <x-button type="submit">Confirm and enable</x-button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.mfa.start') }}" class="admin-account-form">@csrf
                        <label for="admin-mfa-start-password">Current password</label><input id="admin-mfa-start-password" type="password" name="current_password" autocomplete="current-password" required>
                        <x-button type="submit" variant="secondary">{{ $mfaQr ? 'Restart setup' : 'Set up authenticator app' }}</x-button>
                    </form>
                @endif
            </section>
        </div>
    @elseif($section === 'sessions')
        <section class="member-card" aria-labelledby="admin-sessions-title">
            <h2 id="admin-sessions-title">Active sessions</h2>
            @if($sessionsAvailable)
                <p class="admin-muted">Recent active sessions, up to 20. Times use {{ $preferences->timezone }}.</p>
                <ul class="admin-session-list">@forelse($sessions as $session)<li>
                    <strong>{{ $session->description }} @if($session->current) (This session) @endif</strong>
                    <time datetime="{{ \Carbon\CarbonImmutable::createFromTimestamp($session->last_activity)->toIso8601String() }}">Last active {{ \Carbon\CarbonImmutable::createFromTimestamp($session->last_activity)->setTimezone($preferences->timezone)->format($preferences->date_format.' '.$preferences->time_format) }}</time>
                    @unless($session->current)
                        <details><summary>Sign out this session</summary><form method="POST" action="{{ route('admin.settings.sessions.revoke', $session->reference) }}" class="admin-account-form">@csrf
                            <label for="password-{{ $session->reference }}">Current password</label><input id="password-{{ $session->reference }}" type="password" name="current_password" autocomplete="current-password" required>
                            <label class="admin-settings-confirm"><input type="checkbox" name="confirm" value="1" required> Confirm sign out of this session</label>
                            <x-button type="submit" variant="danger">Sign out session</x-button>
                        </form></details>
                    @endunless
                </li>@empty<li>No active sessions to display.</li>@endforelse</ul>
                <details><summary>Sign out all other sessions</summary><form method="POST" action="{{ route('admin.settings.sessions') }}" class="admin-account-form">@csrf<label for="admin-session-password">Current password</label><input id="admin-session-password" type="password" name="current_password" autocomplete="current-password" required><x-button type="submit" variant="secondary">Confirm sign out other sessions</x-button></form></details>
            @else<p class="admin-muted">Session management is unavailable with the current session storage.</p>@endif
        </section>
    @elseif($section === 'notifications')
        <section class="member-card" aria-labelledby="admin-notifications-title">
            <h2 id="admin-notifications-title">Notification preferences</h2>
            <p class="admin-muted">Essential security notifications are always enabled. Account activity stays available in your notifications.</p>
            <p><strong>Account security</strong> <span class="admin-notification-unread">Required</span></p>
            <p class="admin-muted">In-app alerts and security email attempts are enabled for password, MFA, recovery, email, phone and session changes.</p>
            <form method="POST" action="{{ route('admin.notifications.preferences') }}" class="admin-account-form">@csrf @method('PUT')
                <input type="hidden" name="photo_activity_email" value="0">
                <label class="admin-settings-confirm"><input type="checkbox" name="photo_activity_email" value="1" @checked(old('photo_activity_email', $preferences->photo_activity_email ?? true))> Email me about profile photograph changes</label>
                <x-button type="submit">Save preferences</x-button>
            </form>
        </section>
    @elseif($section === 'activity')
        <section class="member-card" aria-labelledby="admin-activity-title">
            <h2 id="admin-activity-title">Your activity history</h2><p class="admin-muted">Read-only administrator access and account activity.</p>
            <form method="GET" action="{{ route('admin.settings.activity') }}" class="admin-account-form">
                <label for="activity-query">Search activity or reference</label><input id="activity-query" name="q" value="{{ request('q') }}" maxlength="32" pattern="[a-zA-Z0-9 ]+">
                <label for="activity-category">Category</label><select id="activity-category" name="category"><option value="">All categories</option>@foreach($activityCategories as $category => $actions)<option value="{{ $category }}" @selected(request('category') === $category)>{{ ucfirst($category) }}</option>@endforeach</select>
                <label for="activity-action">Exact activity key (optional)</label><input id="activity-action" name="action" value="{{ request('action') }}" placeholder="e.g. password_changed" pattern="[a-z_]+" maxlength="32">
                <label for="activity-from">From</label><input id="activity-from" type="date" name="from" value="{{ request('from') }}">
                <label for="activity-to">To</label><input id="activity-to" type="date" name="to" value="{{ request('to') }}">
                <label for="activity-sort">Order</label><select id="activity-sort" name="sort"><option value="newest" @selected(request('sort') !== 'oldest')>Newest first</option><option value="oldest" @selected(request('sort') === 'oldest')>Oldest first</option></select>
                <x-button type="submit" variant="secondary">Filter activity</x-button>
            </form>
            <ul class="admin-session-list">@forelse($activity as $event)<li><strong>{{ \Illuminate\Support\Str::headline($event->action) }}</strong><span>Reference #{{ $event->id }} · {{ ucfirst(collect($activityCategories)->search(fn ($actions) => in_array($event->action, $actions, true)) ?: 'other') }} · Recorded</span><time>{{ \Carbon\CarbonImmutable::parse($event->occurred_at, config('app.timezone'))->setTimezone($preferences->timezone)->format($preferences->date_format.' '.$preferences->time_format) }}</time></li>@empty<li>No activity recorded yet.</li>@endforelse</ul>
            {{ $activity->links() }}
        </section>
    @elseif($section === 'preferences')
        <section class="member-card" aria-labelledby="admin-preferences-title">
            <h2 id="admin-preferences-title">Display preferences</h2>
            <p class="admin-muted">Dates and times apply to your session and activity views. The page size applies to your activity, members, deletion requests and access audit tables.</p>
            <form method="POST" action="{{ route('admin.settings.preferences.update') }}" class="admin-account-form">@csrf @method('PUT')
                <label for="admin-timezone">Timezone</label><select id="admin-timezone" name="timezone">@foreach(\DateTimeZone::listIdentifiers() as $timezone)<option value="{{ $timezone }}" @selected(old('timezone', $preferences->timezone) === $timezone)>{{ $timezone }}</option>@endforeach</select>
                <label for="admin-date-format">Date format</label><select id="admin-date-format" name="date_format">@foreach(['d M Y', 'Y-m-d', 'd/m/Y'] as $format)<option value="{{ $format }}" @selected(old('date_format', $preferences->date_format) === $format)>{{ now()->format($format) }}</option>@endforeach</select>
                <label for="admin-time-format">Time format</label><select id="admin-time-format" name="time_format"><option value="h:i A" @selected(old('time_format', $preferences->time_format) === 'h:i A')>12-hour</option><option value="H:i" @selected(old('time_format', $preferences->time_format) === 'H:i')>24-hour</option></select>
                <label for="admin-per-page">Table results per page</label><select id="admin-per-page" name="activity_per_page">@foreach([10, 20, 50] as $amount)<option value="{{ $amount }}" @selected((int) old('activity_per_page', $preferences->activity_per_page) === $amount)>{{ $amount }}</option>@endforeach</select>
                <label for="admin-sidebar-state">Sidebar</label><select id="admin-sidebar-state" name="sidebar_collapsed"><option value="0" @selected(!(bool) old('sidebar_collapsed', $preferences->sidebar_collapsed ?? false))>Expanded</option><option value="1" @selected((bool) old('sidebar_collapsed', $preferences->sidebar_collapsed ?? false))>Collapsed</option></select>
                <x-button type="submit">Save preferences</x-button>
            </form>
            <form method="POST" action="{{ route('admin.settings.preferences.update') }}" class="admin-account-form">@csrf @method('PUT')
                <input type="hidden" name="timezone" value="Asia/Karachi"><input type="hidden" name="date_format" value="d M Y"><input type="hidden" name="time_format" value="h:i A"><input type="hidden" name="activity_per_page" value="20">
                <input type="hidden" name="sidebar_collapsed" value="0">
                <x-button type="submit" variant="secondary">Reset preferences</x-button>
            </form>
        </section>
    @endif
</x-admin-shell>
@endsection

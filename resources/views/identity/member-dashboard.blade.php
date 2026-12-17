@extends('layouts.app')
@section('title', __('member.dashboard').' — Baham')
@section('content')
<div class="member-shell completion-dashboard"><div class="member-content">
    @php
        [$welcomeBefore, $welcomeAfter] = array_pad(explode(':name', __('completion.welcome'), 2), 2, '');
    @endphp
    <header class="completion-welcome">
        <div class="completion-welcome-copy"><span class="completion-email-badge"><span class="completion-email-badge-icon" aria-hidden="true"><x-registration-icon name="shield" /></span><span>{{ __('member.email_verified') }}</span></span><h1>{{ $welcomeBefore }}<span>{{ auth()->user()->name }}</span>{{ $welcomeAfter }}</h1><p>{{ __('completion.intro') }}</p></div>
        <div class="completion-welcome-art" aria-hidden="true">
            <svg class="completion-welcome-botanical" viewBox="0 0 130 220" fill="none" focusable="false"><g stroke="currentColor" stroke-width="1.5"><path d="M22 220C76 166 28 95 88 18M35 194C76 174 94 137 113 105M45 144C16 118 18 76 25 51"/><path d="M39 185C12 181 5 160 11 149C31 150 43 170 39 185ZM53 166C81 169 94 150 92 137C70 134 55 149 53 166ZM46 124C20 116 16 97 21 86C41 92 49 110 46 124ZM62 96C87 95 101 78 98 64C77 64 63 80 62 96ZM79 52C58 45 57 25 65 15C82 22 88 39 79 52Z" fill="currentColor" fill-opacity=".3"/></g></svg>
            <svg class="completion-arch-definition" width="0" height="0" focusable="false"><defs><clipPath id="member-welcome-arch" clipPathUnits="objectBoundingBox"><path d="M0,1V.34C0,.28 .04,.24 .13,.22C.13,.12 .27,.095 .38,.065C.44,.048 .48,.025 .5,0C.52,.025 .56,.048 .62,.065C.73,.095 .87,.12 .87,.22C.96,.24 1,.28 1,.34V1Z"/></clipPath></defs></svg>
            <div class="completion-welcome-frame"><div><img src="{{ asset('images/homepage/hero.webp') }}" alt="" width="1254" height="1254"></div></div>
        </div>
    </header>
    @if($needsHomeAddress)<x-home-address-reminder />@endif
    <section class="completion-progress member-card" aria-labelledby="completion-title">
        <div class="completion-award" aria-hidden="true">
            <svg class="completion-award-mark" viewBox="0 0 120 120" fill="none" focusable="false">
                <defs>
                    <linearGradient id="completion-ribbon" x1="34" y1="77" x2="48" y2="113" gradientUnits="userSpaceOnUse"><stop stop-color="#F3C829"/><stop offset="1" stop-color="#D8A400"/></linearGradient>
                    <linearGradient id="completion-seal" x1="32" y1="20" x2="89" y2="91" gradientUnits="userSpaceOnUse"><stop stop-color="#F8FFF3"/><stop offset="1" stop-color="#DDF2D2"/></linearGradient>
                </defs>
                <path d="m43 72 18 8-17 31-8-10-12 1 19-30Zm34 0-18 8 17 31 8-10 12 1-19-30Z" fill="url(#completion-ribbon)" stroke="#D1A000" stroke-width="2" stroke-linejoin="round"/>
                <path d="M60 13c5 0 8 5 12 8 5 2 10-1 14 3 4 4 1 9 3 14 3 4 9 7 9 12s-6 8-9 12c-2 5 1 10-3 14-4 4-9 1-14 3-4 3-7 9-12 9s-8-6-12-9c-5-2-10 1-14-3-4-4-1-9-3-14-3-4-9-7-9-12s6-8 9-12c2-5-1-10 3-14 4-4 9-1 14-3 4-3 7-8 12-8Z" fill="url(#completion-seal)" stroke="#087A45" stroke-width="5" stroke-linejoin="round"/>
                <path d="m44 55 11 11 22-24" stroke="#075B37" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div><div><h2 id="completion-title">{{ $progress['complete'] ? __('member.profile_ready') : __('completion.title') }}</h2><p>{{ __('completion.help') }}</p></div>
        <div class="member-progress-card"><strong>{{ $progress['percent'] }}%</strong><span>{{ __('profile.completion') }}</span></div>
        <progress value="{{ $progress['filled'] }}" max="{{ $progress['total'] }}" aria-label="{{ __('profile.completion') }}">{{ $progress['percent'] }}%</progress>
        <small>{{ __('member.progress_count', ['filled' => $progress['filled'], 'total' => $progress['total']]) }}</small>
        <div class="completion-progress-actions"><a class="button completion-continue" data-continue-profile href="{{ $checklist['next_url'] }}">{{ $progress['complete'] ? __('completion.review') : __('completion.continue') }}<x-registration-icon name="arrow" /></a><a class="text-link" href="{{ route('settings.edit') }}">{{ __('settings.title') }}</a></div>
    </section>
    <section class="member-card-grid completion-summary completion-status-summary" aria-label="Verification and visibility">
        <x-identity-verification-card :verification="$identityVerification" :verified-at="auth()->user()->identity_verified_at" :href="route('member.identity-verification')" />
        <section class="member-card profile-visibility-card" id="profile-visibility" aria-labelledby="profile-visibility-title">
            <header class="profile-visibility-heading">
                <span class="profile-visibility-emblem" aria-hidden="true"><x-profile-icon :name="$discoveryReasons ? 'eye-off' : 'eye'" /></span>
                <div class="profile-visibility-heading-copy">
                    <h2 id="profile-visibility-title">{{ __('member.visibility_title') }}</h2>
                    <span @class(['profile-visibility-state', 'is-hidden' => $discoveryReasons, 'is-visible' => ! $discoveryReasons])>{{ $discoveryReasons ? __('member.visibility_hidden') : __('member.visibility_discoverable') }}</span>
                </div>
            </header>
            <p class="profile-visibility-summary">{{ $discoveryReasons ? __('member.visibility_summary_hidden') : __('member.visibility_summary_visible') }}</p>

            @if($discoveryReasons)
                @php
                    $visibilitySteps = [
                        'adult' => ['user-round', 'adult', route('profile.edit').'#profile-section-basic', 'adult_action'],
                        'profile' => ['file-text', 'profile', route('profile.edit'), 'profile_action'],
                        'email' => ['mail', 'email', route('verification.notice'), 'email_action'],
                        'photo' => ['camera', 'photo', route('profile.edit').'#profile-section-photos', 'photo_action'],
                        'consent' => ['badge-check', 'consent', '#publication-consent', 'consent_action'],
                        'inactive' => ['user-minus', 'inactive', route('contact'), 'support_action'],
                        'blocked' => ['ban', 'blocked', route('contact'), 'support_action'],
                        'paused' => ['pause-circle', 'paused', route('settings.edit', ['section' => 'privacy']), 'privacy_action'],
                        'hidden' => ['eye-off', 'hidden', route('settings.edit', ['section' => 'privacy']), 'visibility_action'],
                    ];
                @endphp
                <h3 class="profile-visibility-next-title">{{ __('member.visibility_next_steps') }}</h3>
                <ul class="profile-visibility-steps">
                    @foreach($discoveryReasons as $reason)
                        @if(isset($visibilitySteps[$reason]))
                            @php([$icon, $step, $href, $action] = $visibilitySteps[$reason])
                            <li class="profile-visibility-step">
                                <span @class(['profile-visibility-step-icon', 'is-'.$reason]) aria-hidden="true"><x-profile-icon :name="$icon" /></span>
                                <div class="profile-visibility-step-copy"><strong>{{ __('member.visibility_steps.'.$step.'.title') }}</strong><p>{{ __('member.visibility_steps.'.$step.'.description') }}</p></div>
                                <x-button variant="outline-gold" size="sm" :href="$href" data-direction="forward">{{ __('member.visibility_actions.'.$action) }}<x-registration-icon name="arrow" data-direction="forward" /></x-button>
                            </li>
                        @endif
                    @endforeach
                </ul>
            @endif

            @if($publicationConsent?->consented_at && ! $publicationConsent?->withdrawn_at)
                <div class="profile-visibility-consent-active"><p>{{ __('member.visibility_consent_active') }}</p><form method="POST" action="{{ route('profile.publication-consent') }}">@csrf<input type="hidden" name="action" value="withdraw"><x-button variant="burgundy" size="sm" type="submit">{{ __('member.visibility_withdraw') }}</x-button></form></div>
            @else
                <div class="profile-visibility-consent" id="publication-consent">
                    <p>{{ __('member.visibility_consent_prompt') }}</p>
                    <form method="POST" action="{{ route('profile.publication-consent') }}">@csrf<input type="hidden" name="action" value="grant"><label class="profile-check"><input type="checkbox" name="candidate_declaration" value="1" required> {{ __('member.visibility_consent_declaration') }}</label><x-button variant="gold" size="sm" type="submit">{{ __('member.visibility_save_consent') }}</x-button></form>
                </div>
            @endif
        </section>
    </section>
    <section class="completion-body" aria-labelledby="completion-checklist-heading"><div class="completion-group-heading"><h2 id="completion-checklist-heading">{{ __('completion.checklist_heading') }}</h2><p>{{ __('completion.progress_note') }}</p></div><div class="completion-sections">
        @foreach($checklist['sections'] as $key => $section)
            @php($icon = ['personal' => 'person', 'career' => 'education', 'languages' => 'language', 'biography' => 'leaf', 'preferences' => 'heart', 'privacy' => 'lock'][$key])
            <a class="completion-section" href="{{ $section['url'] }}" data-profile-section="{{ $key }}" data-section-status="{{ $section['status'] }}">
                <span class="completion-section-icon"><x-registration-icon :name="$icon" /></span><span class="completion-status is-{{ $section['status'] }}">{{ __('completion.'.$section['status']) }}</span><div class="completion-section-copy"><h2>{{ __('completion.'.$key) }}</h2><p>{{ __('completion.'.$key.'_help') }}</p></div><div class="completion-section-footer"><small>{{ isset($section['total']) ? __('completion.items', ['filled' => $section['filled'], 'total' => $section['total']]) : __('completion.'.($key === 'privacy' ? 'privacy_note' : 'optional')) }}</small><x-registration-icon name="arrow" class="completion-section-arrow" /></div>
            </a>
        @endforeach
    </div></section>
    @if($checklist['registration_incomplete'])<div class="notice" role="status">{{ __('completion.registration_help') }} <a href="{{ route('contact') }}">{{ __('completion.contact') }}</a></div>@endif
    <section class="completion-account" aria-labelledby="completion-account-heading"><div class="completion-group-heading"><h2 id="completion-account-heading">{{ __('completion.account_heading') }}</h2></div><div class="member-card-grid completion-summary">
        <section class="member-card"><x-registration-icon name="person" /><h2>{{ __('member.my_profile') }}</h2><dl class="member-details"><div><dt>{{ __('profile.display_name') }}</dt><dd>{{ $profile?->display_name ?: __('member.not_added') }}</dd></div><div><dt>{{ __('profile.city') }}</dt><dd>{{ $profile?->city ?: __('member.not_added') }}</dd></div></dl></section>
        <section class="member-card"><x-registration-icon name="heart" /><h2>{{ __('profile.preferences') }}</h2><dl class="member-details"><div><dt>{{ __('member.preferred_age') }}</dt><dd>{{ $preference?->age_min && $preference?->age_max ? $preference->age_min.'–'.$preference->age_max : __('member.not_added') }}</dd></div><div><dt>{{ __('profile.preferred_locations') }}</dt><dd>{{ $preference?->locations ?: __('member.not_added') }}</dd></div></dl></section>
        <section class="member-card"><x-registration-icon name="lock" /><h2>{{ __('member.account_security') }}</h2><p>{{ __('member.email_verified') }}</p><span class="member-account-email" dir="ltr">{{ auth()->user()->email }}</span><a class="text-link" href="{{ route('settings.edit', ['section' => 'security']) }}">{{ __('member.manage_security') }} →</a></section>
    </div>
    </section><div class="completion-resources">
    <section class="member-card member-privacy-card"><x-registration-icon name="shield-lock" /><div><h2>{{ __('member.private_profile') }}</h2><p>{{ __('member.private_help') }}</p><p class="member-muted">{{ $profile?->visible ? __('member.future_visibility') : __('member.visibility_private') }}</p></div></section>
    <section class="member-card completion-support"><h2>{{ __('completion.support') }}</h2><p>{{ __('completion.support_help') }}</p><div><a href="{{ route('safety') }}">{{ __('completion.safety') }}</a><a href="{{ route('contact') }}">{{ __('completion.contact') }}</a></div></section>
    <aside class="completion-benefits"><x-registration-icon name="shield" /><h2>{{ __('completion.why') }}</h2><p>{{ __('completion.why_intro') }}</p><ul>@foreach(['benefit_one', 'benefit_two', 'benefit_three'] as $benefit)<li><x-registration-icon name="tick" />{{ __('completion.'.$benefit) }}</li>@endforeach</ul></aside>
    </div>
    @if($deletionRequested)<div class="notice" role="status">{{ __('member.deletion_pending') }} <a href="{{ route('settings.edit') }}">{{ __('settings.title') }}</a></div>@endif
</div></div>
@endsection

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon.png') }}">
    <title>@yield('title', 'Baham — Marriage Bureau')</title>
    <meta name="description" content="@yield('description', 'Discover Baham, a considered approach to marriage, starting in Quetta.')">
    @if(request()->routeIs('home'))
        <link rel="canonical" href="{{ route('home') }}">
        <meta property="og:title" content="Baham — Meaningful Matches, Thoughtful Beginnings">
        <meta property="og:description" content="Discover Baham, a thoughtful marriage bureau for adults and families, starting in Quetta.">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ route('home') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php($dashboardLayout = auth()->check() && request()->is('member', 'member/*', 'agent', 'agent/*', 'admin', 'admin/*'))
@php($adminSidebar = $dashboardLayout && auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin && auth()->user()->can('access-admin-workspace'))
<body id="top" @class(['dashboard-layout' => $dashboardLayout]) @if($adminSidebar) data-admin-sidebar-url="{{ route('admin.settings.sidebar') }}" data-admin-sidebar-collapsed="{{ (int) (\Illuminate\Support\Facades\DB::table('admin_display_preferences')->where('user_id', auth()->id())->value('sidebar_collapsed') ?? 0) }}" @endif>
    <a class="skip-link" href="#main-content">{{ __('Skip to content') }}</a>
    @if($dashboardLayout)
        <x-dashboard-header />
    @else
    <div class="brand-bar"><div class="page-width brand-bar-inner">
        <span class="brand-bar-message"><svg class="header-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 12 4-4 4 1 2-2 5 1 5 4-3 4-2-1-3 3-2-1-2 1-3-3-2 1-3-4Z"/><path d="m9 10 3-2 3 2c1 .7 2 .6 3 0M7 15l2 2m1-3 3 3m-1-5 4 4"/></svg> A thoughtful beginning for families in Pakistan</span>
        <div class="brand-bar-values">
            <span><svg class="header-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg> Privacy first</span>
            <span><svg class="header-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg> Mutual consent</span>
            <span><svg class="header-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path d="M6 20v-2a6 6 0 0 1 12 0v2M5 7a2.5 2.5 0 0 0 0 5m14-5a2.5 2.5 0 0 1 0 5M2 19v-1a4 4 0 0 1 3-4m17 5v-1a4 4 0 0 0-3-4"/></svg> Adults 18+</span>
        </div>
    </div></div>
    <header class="site-header">
        <div class="page-width header-content">
            <a class="brand" href="{{ route('home') }}" aria-label="Baham home" lang="en" dir="ltr"><img class="brand-logo" src="{{ asset('images/brand/logo-dark.png') }}" alt="Baham Marriage Bureau" width="210" height="74"></a>
            <div class="header-quick-actions">
                @auth
                    <x-account-menu />
                @else
                    <a class="header-login" href="{{ route('login') }}"><svg class="account-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="7" r="3"/><path d="M4 20v-2a6 6 0 0 1 10-4.5M16 19l4-4m0 0h-3m3 0v3"/></svg>{{ __('Log in') }}</a>
                    <a class="button button-small header-join" href="{{ route('register') }}"><svg class="account-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="7" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2m3-9v6m-3-3h6"/></svg>{{ __('Join Baham') }}</a>
                @endauth
                <x-header-locale variant="quick" />
            </div>
            <button class="menu-toggle baham-interactive" type="button" aria-expanded="false" aria-controls="site-navigation" data-menu-toggle hidden><span>{{ __('Menu') }}</span><span class="menu-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span></button>
            <nav id="site-navigation" class="public-navigation" aria-label="Main navigation">
                <button class="menu-close baham-interactive" type="button" data-menu-close aria-label="{{ __('support.close_menu') }}" hidden><span aria-hidden="true">×</span></button>
                <div class="nav-links">
                @foreach(['home' => 'Home', 'how-it-works' => 'How it works', 'membership' => 'Membership', 'personal-matchmaking' => 'Personal matchmaking', 'about' => 'About', 'faq' => 'FAQ', 'contact' => 'Contact'] as $name => $label)
                    <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif>
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            @switch($name)
                                @case('home')<path d="m3 11 9-8 9 8M5 10v10h14V10M9 20v-6h6v6"/>@break
                                @case('how-it-works')<path d="m12 3 1.5 4.5L18 9l-4.5 1.5L12 15l-1.5-4.5L6 9l4.5-1.5L12 3Zm6 11 .8 2.2L21 17l-2.2.8L18 20l-.8-2.2L15 17l2.2-.8L18 14Z"/>@break
                                @case('membership')<circle cx="12" cy="8" r="3"/><path d="M6 20v-2a6 6 0 0 1 12 0v2M5 8a2 2 0 0 0 0 4m14-4a2 2 0 0 1 0 4M2 19v-1a4 4 0 0 1 3-4m17 5v-1a4 4 0 0 0-3-4"/>@break
                                @case('personal-matchmaking')<path d="M20.8 5.6a5.3 5.3 0 0 0-7.5 0L12 6.9l-1.3-1.3a5.3 5.3 0 0 0-7.5 7.5l1.3 1.3L12 22l7.5-7.6 1.3-1.3a5.3 5.3 0 0 0 0-7.5Z"/>@break
                                @case('about')<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>@break
                                @case('faq')<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4 2c-1 .7-1.5 1.2-1.5 2.5m0 3h.01"/>@break
                                @case('contact')<path d="M5 3 3 5c-.6.6 0 4 4 8s7.4 4.6 8 4l2-2-3-3-2 1c-1.4-.6-2.8-2-3.5-3.5l1-2L6.5 3H5Z"/>@break
                            @endswitch
                        </svg><span>{{ __($label) }}</span></a>
                @endforeach
                </div>
                <div class="nav-actions">
                @auth
                    <x-account-menu />
                @else
                    <a class="login-link" href="{{ route('login') }}" @if(request()->routeIs('login')) aria-current="page" @endif><svg class="account-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="7" r="3"/><path d="M4 20v-2a6 6 0 0 1 10-4.5M16 19l4-4m0 0h-3m3 0v3"/></svg>{{ __('Log in') }}</a>
                    <a class="button button-small nav-join" href="{{ route('register') }}"><svg class="account-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="7" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2m3-9v6m-3-3h6"/></svg>{{ __('Join Baham') }}</a>
                @endauth
                <x-header-locale variant="menu" />
                </div>
            </nav>
        </div>
    </header>
    @endif
    <main id="main-content" class="main-content @yield('main-class', 'page-width content-page') {{ request()->is('member', 'member/*', 'agent', 'agent/*', 'admin', 'admin/*') ? 'workspace-typography' : '' }}" tabindex="-1" @if(!request()->is('member', 'member/*', 'agent', 'agent/*', 'admin', 'admin/*') && !request()->routeIs('register', 'login', 'password.*', 'verification.*')) lang="en" dir="ltr" @endif>
        @php($toastMessages = collect(['success' => session('toast') ?? session('success') ?? (session('password_reset_complete') ? null : session('status')), 'error' => session('toast_error') ?? session('error'), 'warning' => session('toast_warning') ?? session('warning'), 'info' => session('toast_info') ?? session('info')])->filter(fn ($message) => is_string($message) && $message !== '')->unique())
        <div class="baham-toast-region" data-toast-region data-toast-dismiss-label="{{ __('alerts.dismiss') }}" data-toast-title-success="{{ __('alerts.saved_title') }}" data-toast-title-error="{{ __('alerts.error_title') }}" data-toast-title-warning="{{ __('alerts.warning_title') }}" data-toast-title-info="{{ __('alerts.info_title') }}" aria-live="polite" aria-atomic="false">
            @foreach($toastMessages as $type => $message)<x-toast :type="$type" :recipient="request()->routeIs('verification.notice') && $message === __('otp.sent') ? auth()->user()?->email : null">{{ $message }}</x-toast>@endforeach
            @if(session('preferences_saved'))<x-toast type="success" :title="__('match_preferences.saved_title')">{{ __('match_preferences.saved_message') }}</x-toast>@endif
            @if(session('test_outcome'))<x-toast type="info">{{ __('bank_preview.'.session('test_outcome')) }}</x-toast>@endif
        </div>
        @if(!request()->routeIs('register', 'login', 'password.*', 'verification.*'))
        @if($errors->any())
            <x-alert type="error" :title="__('identity.review_errors')"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alert>
        @endif
        @endif
        @yield('content')
    </main>
    @unless($dashboardLayout)
    <footer class="site-footer">
        <div class="page-width footer-grid" lang="en" dir="ltr">
            <div><a class="brand footer-brand" href="{{ route('home') }}"><img class="footer-logo" src="{{ asset('images/brand/logo-white.png') }}" alt="Baham Marriage Bureau" width="210" height="74"></a><p>Meaningful beginnings.<br>Thoughtful introductions.</p><p class="footer-caption">Starting in Quetta, Pakistan.<br>For adults seeking marriage.</p></div>
            <div><h2>Explore</h2><a href="{{ route('how-it-works') }}">How it works</a><a href="{{ route('membership') }}">Membership</a><a href="{{ route('personal-matchmaking') }}">Personal matchmaking</a><a href="{{ route('about') }}">About Baham</a></div>
            <div><h2>Here to help</h2><a href="{{ route('faq') }}">Common questions</a><a href="{{ route('safety') }}">Safety guidance</a><a href="{{ route('contact') }}">Contact</a><a href="{{ route('agent.apply') }}">Become a matchmaker</a></div>
            <div><h2>A considered beginning</h2><p>Explore the service as we prepare to welcome our first members.</p><a class="footer-cta" href="{{ route('register') }}">Registration information</a></div>
        </div>
        <div class="page-width footer-bottom" lang="en" dir="ltr"><span>© {{ now()->year }} Baham — Marriage Bureau</span><div><a href="{{ route('privacy') }}">Privacy notice</a><a href="{{ route('terms') }}">Terms</a></div></div>
    </footer>
    <div class="floating-actions" aria-label="{{ __('support.quick_actions') }}">
        @php($whatsappNumber = config('services.whatsapp.number'))
        @if(is_string($whatsappNumber) && preg_match('/\A[1-9][0-9]{7,14}\z/', $whatsappNumber))
            <a class="floating-action floating-action-whatsapp" href="https://wa.me/{{ $whatsappNumber }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('support.whatsapp') }}" title="{{ __('support.whatsapp') }}">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.5 3.5A11.9 11.9 0 0 0 12 0 12 12 0 0 0 1.6 18L0 24l6.2-1.6A12 12 0 0 0 12 24h.1A12 12 0 0 0 20.5 3.5ZM12 22a10 10 0 0 1-5.1-1.4l-.4-.2-3.7 1 1-3.6-.3-.4a10 10 0 1 1 8.5 4.6Zm5.5-7.5c-.3-.2-1.8-.9-2.1-1-.3-.1-.5-.2-.7.2l-1 1.1c-.2.2-.4.3-.7.1-1-.5-1.9-1-2.7-1.7-.7-.6-1.3-1.4-1.8-2.2-.2-.3 0-.5.1-.7l.5-.6.3-.5c.1-.2.1-.4 0-.6l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.1 1.1-1.1 2.7s1.2 3.1 1.4 3.3c.2.2 2.3 3.6 5.6 5 2.8 1.2 3.4 1 4 1 .6-.1 1.8-.7 2-1.3.3-.7.3-1.2.2-1.3-.1-.2-.3-.2-.7-.4Z"/></svg>
            </a>
        @endif
        <a class="floating-action floating-action-top" href="#top" aria-label="{{ __('support.back_to_top') }}" title="{{ __('support.back_to_top') }}">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
    </div>
    @endunless
</body>
</html>

@extends('layouts.app')
@section('main-class', 'page-width content-page auth-page')
@section('content')
<div class="auth-shell auth-shell--registration {{ request()->routeIs('register') ? '' : 'auth-shell--login' }} {{ request()->routeIs('password.*', 'verification.*') || session('password_reset_complete') ? 'auth-shell--recovery' : '' }}">
    <x-registration-aside :compact="!request()->routeIs('register')" />
    <section class="auth-panel" aria-labelledby="account-heading">
            <svg class="registration-panel-ornament" viewBox="0 0 120 120" fill="none" aria-hidden="true" focusable="false">
                <defs><pattern id="registration-tile" width="40" height="40" patternUnits="userSpaceOnUse"><path d="m20 1 6 12 13 7-13 7-6 12-6-12-13-7 13-7Z" stroke="currentColor" stroke-width=".65"/><path d="m20 9 11 11-11 11L9 20Z" stroke="currentColor" stroke-width=".65"/></pattern><radialGradient id="registration-tile-fade" cx="1" cy="0" r="1"><stop stop-color="white"/><stop offset="1" stop-color="black"/></radialGradient><mask id="registration-tile-mask"><rect width="120" height="120" fill="url(#registration-tile-fade)"/></mask></defs>
                <rect width="120" height="120" fill="url(#registration-tile)" mask="url(#registration-tile-mask)"/>
            </svg>
        <img class="auth-panel-logo" src="{{ asset('images/brand/logo-dark.png') }}" alt="Baham Marriage Bureau" width="210" height="74">
        @yield('account-emblem')
        <h1 id="account-heading">@yield('account-title')</h1>
        <p>@yield('account-intro')</p>
        @if($errors->any())
            <div class="account-feedback account-feedback--error" role="alert">
                <x-registration-icon name="shield" /><div><strong>{{ __('identity.review_errors') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            </div>
        @endif
        @yield('form')
    </section>
</div>
@endsection

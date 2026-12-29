@extends('layouts.app')
@section('title', 'Baham — Meaningful Matches, Thoughtful Beginnings')
@section('description', 'Discover Baham, a thoughtful marriage bureau for adults and families, starting in Quetta.')
@section('main-class', 'home-page')
@section('content')
<section class="new-hero" aria-labelledby="welcome-heading">
    <div class="page-width new-hero-grid">
        <div class="new-hero-copy">
            <p class="eyebrow">Meaningful matches. Beautiful beginnings.</p>
            <h1 id="welcome-heading">Find a meaningful match with <em>Baham.</em></h1>
            <p class="lead">A thoughtful approach to bringing individuals and families together, with privacy, mutual respect and room for your choices.</p>
            <div class="button-row"><a class="button home-gold-button" href="{{ route('register') }}"><x-home-icon name="person" /> Registration information <span aria-hidden="true">→</span></a><a class="home-outline-button" href="{{ route('how-it-works') }}"><x-home-icon name="play" /> How it works</a></div>
            <p class="home-availability">{{ config('identity.accounts_enabled') && config('mail.default') === 'smtp' ? 'For adults 18+. Email verification is required.' : 'For adults 18+. Registration and verification are not open yet.' }}</p>
            <div class="hero-values"><span><x-home-icon name="shield" /> Thoughtful verification</span><span><x-home-icon name="lock" /> Privacy first</span><span><x-home-icon name="people" /> Family-friendly</span></div>
        </div>
        <div class="new-hero-art">
            <svg class="hero-clip-definition" aria-hidden="true" focusable="false"><defs><clipPath id="hero-mughal-arch" clipPathUnits="objectBoundingBox"><path d="M 0,1 L 0,.42 C 0,.32 .05,.27 .12,.26 C .13,.15 .24,.12 .36,.09 C .43,.07 .47,.04 .5,0 C .53,.04 .57,.07 .64,.09 C .76,.12 .87,.15 .88,.26 C .95,.27 1,.32 1,.42 L 1,1 Z"/></clipPath></defs></svg>
            <div class="hero-arch"><img src="{{ asset('images/homepage/hero.webp') }}" alt="A couple in traditional South Asian wedding attire" width="1254" height="1254" fetchpriority="high"></div>
            <div class="hero-photo-stack" aria-label="Family and togetherness">
                <div class="hero-photo-card"><img src="{{ asset('images/homepage/family.webp') }}" alt="A family spending time together" width="1254" height="1254"></div>
                <div class="hero-photo-card"><img src="{{ asset('images/homepage/together.webp') }}" alt="A couple spending time together" width="1254" height="1254"></div>
                <div class="hero-photo-card"><img src="{{ asset('images/homepage/consultation.webp') }}" alt="A family in conversation" width="1672" height="941"></div>
            </div>
        </div>
    </div>
</section>
<section class="home-find page-width" aria-labelledby="find-heading">
    <div class="home-find-panel">
        <h2 id="find-heading"><x-home-icon name="search" /> Find Your Match</h2>
        <p>Profile search is being prepared. The filters shown here are not active yet.</p>
        <div class="home-find-fields">
            <label>I'm looking for <select disabled><option>To be available</option></select></label>
            <label>Age range <select disabled><option>18 and above</option></select></label>
            <label>Location <select disabled><option>To be available</option></select></label>
            <label>Education <select disabled><option>To be available</option></select></label>
            @guest
                <a class="button home-gold-button" href="{{ route('login') }}" data-search-dialog-open><x-home-icon name="search" /> Search profiles</a>
            @else
                @can('view-synthetic-discovery')
                    <a class="button home-gold-button" href="{{ route('discovery.preview') }}"><x-home-icon name="search" /> Open profile preview</a>
                @else
                    <a class="button home-gold-button" href="{{ route('how-it-works') }}"><x-home-icon name="search" /> Search information</a>
                @endcan
            @endguest
        </div>
    </div>
</section>
@guest
<dialog class="search-dialog" aria-labelledby="search-dialog-title" aria-describedby="search-dialog-description">
    <div class="search-dialog-layout">
        <aside class="search-dialog-visual">
            <img src="{{ asset('images/homepage/hero.webp') }}" alt="A couple in traditional South Asian wedding attire" width="1254" height="1254">
            <div class="search-dialog-visual-copy"><span class="search-dialog-kicker">Baham Marriage Bureau</span><p>A thoughtful beginning, shaped by your choices.</p></div>
        </aside>
        <section class="search-dialog-content">
            <button type="button" class="search-dialog-close baham-interactive" aria-label="Close sign in dialog" data-search-dialog-close><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
            <img class="search-dialog-logo" src="{{ asset('images/brand/logo-dark.png') }}" alt="Baham Marriage Bureau" width="210" height="74">
            <h2 id="search-dialog-title">Welcome Back</h2>
            <p id="search-dialog-description">Sign in to continue with Baham. Profile search is being prepared and is not available yet.</p>
            @if((config('identity.accounts_enabled') && config('mail.default') === 'smtp') || (app()->environment(['local', 'testing']) && config('identity.preview_enabled') && in_array(config('mail.default'), ['log', 'array'], true)))
                <form method="POST" action="{{ route('login') }}" class="search-dialog-form">
                    @csrf
                    <label for="search-login-email">Email address <span aria-hidden="true">*</span></label>
                    <div class="search-dialog-input"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg><input id="search-login-email" name="email" type="email" autocomplete="username" placeholder="Enter your email address" required></div>
                    <label for="search-login-password">Password <span aria-hidden="true">*</span></label>
                    <div class="search-dialog-input"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg><input id="search-login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required><button class="search-password-toggle baham-interactive" type="button" data-password-toggle="search-login-password" data-show-label="{{ __('account.show_password_full') }}" data-hide-label="{{ __('account.hide_password_full') }}" aria-label="{{ __('account.show_password_full') }}" aria-controls="search-login-password" aria-pressed="false" hidden><x-registration-icon name="eye" /></button></div>
                    <div class="search-dialog-form-options"><label><input type="checkbox" name="remember" value="1"> Remember me</label><a href="{{ route('password.request') }}">Forgot password?</a></div>
                    <button class="search-dialog-submit baham-interactive" type="submit">Log In <span aria-hidden="true">→</span></button>
                </form>
                <p class="search-dialog-register">New to Baham? <a href="{{ route('register') }}">Registration information</a></p>
            @else
                <div class="search-dialog-unavailable"><span aria-hidden="true">i</span><p>Registration and account access are not open yet.</p></div>
                <a class="search-dialog-submit search-dialog-account-link" href="{{ route('login') }}">Account information <span aria-hidden="true">→</span></a>
                <p class="search-dialog-register"><a href="{{ route('register') }}">Registration information</a></p>
            @endif
        </section>
    </div>
</dialog>
@endguest
<div class="home-values"><div class="page-width"><span><x-home-icon name="people" /> A considered approach</span><span><x-home-icon name="heart" /> Mutual interest</span><span><x-home-icon name="shield" /> Privacy and choice</span><span><x-home-icon name="handshake" /> Personal support</span><span><x-home-icon name="globe" /> Local beginnings</span></div></div>
<section class="home-section page-width home-steps" aria-labelledby="journey-heading">
    <div class="home-section-center"><p class="eyebrow">A thoughtful introduction</p><h2 id="journey-heading">How Baham Works</h2><p>A clear, considered path toward a meaningful connection.</p></div>
    <ol class="home-steps-grid"><li><span><x-home-icon name="person" /></span><h3>Create a profile</h3><p>Share what matters to you when registration opens.</p></li><li><span><x-home-icon name="search" /></span><h3>Explore matches</h3><p>Consider suitable profiles and your preferences.</p></li><li><span><x-home-icon name="chat" /></span><h3>Express interest</h3><p>Move forward only when both people agree.</p></li><li><span><x-home-icon name="heart" /></span><h3>Take it forward</h3><p>Follow the payment and separate consent process.</p></li></ol>
</section>
<section class="home-section home-membership" aria-labelledby="plans-heading"><div class="page-width home-plans-layout"><div class="home-plans-intro"><p class="eyebrow">Membership</p><h2 id="plans-heading">Choose a plan that suits you.</h2><p>Start free, or choose a paid plan when you want more. Prices are monthly, in Pakistani rupees, and a paid plan starts once Baham verifies your payment.</p><a class="text-link" href="{{ route('membership') }}">Compare all plan features</a></div><div class="home-plan-grid">
    @inject('catalog', 'App\Modules\Billing\MembershipCatalog')
    @foreach($catalog->publicPlans() as $plan)
    <article class="home-plan {{ $plan['code'] === 'premium' ? 'home-plan-premium' : '' }}" aria-labelledby="home-plan-{{ $plan['code'] }}">
        <p class="home-plan-name" id="home-plan-{{ $plan['code'] }}">{{ __('member_membership.'.$plan['code']) }}</p>
        <h3 class="home-plan-price">@if($plan['monthly_minor'] > 0)<span dir="ltr">PKR {{ \App\Modules\Billing\ManualPayments::formatMinor($plan['monthly_minor']) }}</span> <small>/ month</small>@else Free @endif</h3>
        @if($plan['previous'])<p class="home-plan-lead">Everything in {{ __('member_membership.'.$plan['previous']) }}, plus:</p>@endif
        <ul class="home-plan-features">@foreach($plan['added'] as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul>
        @include('public.partials.plan-action', ['plan' => $plan['code'], 'size' => 'sm'])
    </article>
    @endforeach
</div></div></section>
<section class="home-personal"><div class="page-width home-personal-grid"><div class="home-personal-image"><img src="{{ asset('images/homepage/consultation.webp') }}" alt="A couple talking with a matchmaker" width="1672" height="941" loading="lazy"></div><div><p class="eyebrow">Personal matchmaking</p><h2>Need more personalized support?</h2><p>Our planned matchmaking service will help individuals and families explore suitable introductions with care and discretion.</p><ul><li>Thoughtful guidance</li><li>Personalized introductions</li><li>Privacy and consent</li></ul><a class="button home-gold-button" href="{{ route('personal-matchmaking') }}">Explore personal matchmaking <span aria-hidden="true">→</span></a></div></div></section>
<section class="home-section page-width" aria-labelledby="stories-heading"><div class="home-section-center"><p class="eyebrow">Illustrative examples</p><h2 id="stories-heading">Meaningful beginnings.</h2><p>These fictional examples illustrate the kind of journey Baham hopes to support. They are not customer stories.</p></div><div class="home-story-grid"><article><span aria-hidden="true">♡</span><h3>A thoughtful introduction</h3><p>Two people take time to learn about each other's values before deciding together how to proceed.</p><strong>Fictional example</strong></article><article><span aria-hidden="true">✧</span><h3>Support from family</h3><p>A family helps with the search while each individual stays in control of their own choices.</p><strong>Fictional example</strong></article></div></section>
<section class="home-section page-width home-privacy"><div class="home-privacy-mark" aria-hidden="true">♡</div><div><p class="eyebrow">Privacy and safety</p><h2>Your choices come first.</h2><p>We are building Baham around adult participation, privacy controls and mutual consent. Verification is planned; no identity documents or private photographs are being collected yet.</p><a class="text-link" href="{{ route('safety') }}">Read our safety guidance</a></div></section>
<section class="home-section home-insights"><div class="page-width"><div class="home-section-center"><p class="eyebrow">Advice &amp; resources</p><h2>Marriage &amp; relationship insights</h2><p>Thoughtful starting points for conversations that matter.</p></div><div class="home-insights-grid">
    <article><img src="{{ asset('images/homepage/rings.webp') }}" alt="Wedding rings and flowers" loading="lazy"><div><p class="eyebrow">Shared values</p><h3>Choosing a compatible life partner</h3><p>Talk openly about your values, priorities and hopes for the future.</p></div></article>
    <article><img src="{{ asset('images/homepage/planning.webp') }}" alt="A couple planning together" loading="lazy"><div><p class="eyebrow">Family guidance</p><h3>Involving your family thoughtfully</h3><p>Include trusted family while respecting each person's own decisions.</p></div></article>
    <article><img src="{{ asset('images/homepage/together.webp') }}" alt="A couple spending time together" loading="lazy"><div><p class="eyebrow">Relationships</p><h3>Building a strong connection</h3><p>Make space for honest communication, patience and mutual respect.</p></div></article>
</div></div></section>
<section class="home-section faq-section page-width"><div><p class="eyebrow">Frequently asked questions</p><h2>Common questions.</h2><p>Find out more about Baham and the service we are preparing.</p><a class="text-link" href="{{ route('faq') }}">View all questions</a></div><x-faq-list /></section>
<section class="home-final"><div class="page-width"><p class="eyebrow">A meaningful beginning</p><h2>Ready for your next chapter?</h2><p>Explore Baham as we prepare to welcome members.</p><a class="button home-gold-button" href="{{ route('register') }}">Registration information <span aria-hidden="true">→</span></a></div></section>
@endsection

@extends('layouts.app')
@section('title', __('member_navigation.unlocked_contacts').' — Baham')
@section('content')
<x-member-shell :title="__('member_navigation.unlocked_contacts')" :show-heading="false">
    <div class="profile-search-page">
        <header class="profile-search-heading">
            <span class="profile-search-emblem"><x-registration-icon name="sidebar-lock-open" /></span>
            <div>
                <p class="eyebrow">{{ __('member_navigation.find_match') }}</p>
                <h1>{{ __('member_navigation.unlocked_contacts') }}</h1>
                <p>{{ __('unlocked_contacts.intro') }}</p>
            </div>
        </header>

        <section class="profile-search-empty profile-search-no-results" aria-labelledby="contact-sharing-status">
            <span class="profile-search-no-results-icon" aria-hidden="true"><x-profile-icon name="lock" /></span>
            <h2 id="contact-sharing-status">{{ __('unlocked_contacts.unavailable') }}</h2>
            <p>{{ __('unlocked_contacts.private') }}</p>
            @if($interestsAvailable)
                <x-button variant="emerald" :href="route('discovery.interests')"><x-registration-icon name="sidebar-heart" />{{ __('member_navigation.interest_requests') }}</x-button>
            @endif
        </section>

        <section aria-labelledby="contact-sharing-requirements">
            <div class="completion-group-heading">
                <h2 id="contact-sharing-requirements">{{ __('unlocked_contacts.requirements') }}</h2>
            </div>
            <div class="member-card-grid">
                <article class="member-card">
                    <x-registration-icon name="sidebar-shield-check" />
                    <h3>{{ __('unlocked_contacts.verification') }}</h3>
                    <p>{{ __('unlocked_contacts.verification_help') }}</p>
                    <x-button variant="secondary" size="sm" :href="route('member.identity-verification')">{{ __('member_navigation.verification') }}</x-button>
                </article>
                <article class="member-card">
                    <x-registration-icon name="sidebar-wallet" />
                    <h3>{{ __('unlocked_contacts.payments') }}</h3>
                    <p>{{ __('unlocked_contacts.payments_help') }}</p>
                </article>
                <article class="member-card">
                    <x-registration-icon name="sidebar-heart-handshake" />
                    <h3>{{ __('unlocked_contacts.consent') }}</h3>
                    <p>{{ __('unlocked_contacts.consent_help') }}</p>
                </article>
            </div>
        </section>
    </div>
</x-member-shell>
@endsection

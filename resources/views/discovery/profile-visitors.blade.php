@extends('layouts.app')
@section('title', __('member_navigation.profile_visitors').' — Baham')
@section('content')
<x-member-shell :title="__('member_navigation.profile_visitors')" :show-heading="false">
    <div class="profile-search-page">
        <header class="profile-search-heading">
            <span class="profile-search-emblem"><x-registration-icon name="sidebar-eye" /></span>
            <div>
                <p class="eyebrow">{{ __('member_navigation.find_match') }}</p>
                <h1>{{ __('member_navigation.profile_visitors') }}</h1>
                <p>{{ __('profile_visitors.intro') }}</p>
            </div>
        </header>

        @if(! $enabled)
            <section class="profile-search-empty profile-search-no-results" aria-labelledby="profile-visitors-status">
                <span class="profile-search-no-results-icon" aria-hidden="true"><x-registration-icon name="sidebar-eye" /></span>
                <h2 id="profile-visitors-status">{{ __('profile_visitors.disabled') }}</h2>
                <p>{{ __('profile_visitors.disabled_help') }}</p>
            </section>
        @elseif($counts === null)
            <section class="profile-search-empty profile-search-no-results" role="alert">
                <h2>{{ __('profile_visitors.unavailable') }}</h2>
                <x-button variant="emerald" :href="route('discovery.profile-visitors')">{{ __('profile_visitors.retry') }}</x-button>
            </section>
        @else
            <dl class="member-card-grid profile-visitor-totals" aria-label="{{ __('profile_visitors.totals') }}">
                <div class="member-card">
                    <dt>{{ __('profile_visitors.total') }}</dt>
                    <dd>{{ number_format((int) $counts->total) }}</dd>
                </div>
                <div class="member-card">
                    <dt>{{ __('profile_visitors.recent') }}</dt>
                    <dd>{{ number_format((int) $counts->recent) }}</dd>
                </div>
            </dl>
            @if((int) $counts->total === 0)
                <section class="profile-search-empty profile-search-no-results" aria-labelledby="profile-visitors-empty">
                    <h2 id="profile-visitors-empty">{{ __('profile_visitors.empty') }}</h2>
                </section>
            @endif
        @endif
    </div>
</x-member-shell>
@endsection

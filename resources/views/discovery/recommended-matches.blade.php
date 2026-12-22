@extends('layouts.app')
@section('title', __('member_navigation.recommended_matches').' — Baham')
@section('content')
<x-member-shell :title="__('member_navigation.recommended_matches')" :show-heading="false">
    <div class="profile-search-page" data-pending-message="{{ __('search_profiles.pending_action') }}" data-dialog-close-label="{{ __('Cancel') }}">
        <header class="profile-search-heading">
            <span class="profile-search-emblem"><x-registration-icon name="sidebar-heart-handshake" /></span>
            <div>
                <p class="eyebrow">{{ __('member_navigation.find_match') }}</p>
                <h1>{{ __('member_navigation.recommended_matches') }}</h1>
                <p>{{ __('recommended_matches.intro') }}</p>
            </div>
        </header>

        <div class="profile-search-utility-actions">
            <x-button variant="outline-gold" :href="route('member.preferences')"><x-registration-icon name="sidebar-sliders-horizontal" />{{ __('recommended_matches.edit_preferences') }}</x-button>
            <x-button variant="secondary" :href="route('discovery.search')"><x-registration-icon name="search" />{{ __('member_navigation.search_profiles') }}</x-button>
        </div>

        @if($errors->any())
            <div class="baham-alert baham-alert-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if($ageNotApplied)
            <p class="profile-search-preference-note">{{ __('search_profiles.age_preference_not_applied') }}</p>
        @endif
        @if($results && $results->isNotEmpty())
            <div class="profile-search-results-toolbar">
                <p class="profile-search-count"><strong>{{ $results->total() }}</strong> {{ trans_choice('recommended_matches.result_count', $results->total()) }}</p>
            </div>
            <div class="profile-search-results">
                @foreach($results as $result)
                    <x-discovery-profile-card :result="$result" :profile-url="route('discovery.search.profile', ['profileId' => $result['id'], 'from' => 'recommendations'])" recommendations />
                @endforeach
            </div>
            @if($results->hasPages())
                <div class="profile-search-pagination-footer">
                    <p class="profile-search-range-summary">{{ __('search_profiles.showing_results', ['from' => $results->firstItem(), 'to' => $results->lastItem(), 'total' => $results->total()]) }}</p>
                    <x-discovery-pagination :results="$results" :label="__('member_navigation.recommended_matches')" />
                </div>
            @endif
        @else
            <section class="profile-search-empty profile-search-no-results" aria-labelledby="recommendations-status" role="{{ $status >= 400 ? 'alert' : 'status' }}">
                <span class="profile-search-no-results-icon" aria-hidden="true"><x-registration-icon name="sidebar-heart-handshake" /></span>
                <h2 id="recommendations-status">{{ __($status === 503 ? 'recommended_matches.try_again_title' : ($message ? 'recommended_matches.review_preferences' : 'recommended_matches.empty_title')) }}</h2>
                <p>{{ $message ?? __('recommended_matches.empty_help') }}</p>
                @if($status === 503)
                    <x-button variant="emerald" :href="route('member.recommended-matches')">{{ __('recommended_matches.try_again') }}</x-button>
                @endif
            </section>
        @endif
    </div>
</x-member-shell>
@endsection

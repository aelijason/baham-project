@extends('layouts.app')
@section('title', __('member_navigation.saved_profiles').' — Baham')
@section('content')
<x-member-shell :title="__('member_navigation.saved_profiles')" :show-heading="false">
    <div class="profile-search-page" data-pending-message="{{ __('search_profiles.pending_action') }}" data-dialog-close-label="{{ __('Cancel') }}">
        <header class="profile-search-heading">
            <span class="profile-search-emblem"><x-registration-icon name="sidebar-bookmark" /></span>
            <div>
                <p class="eyebrow">{{ __('member_navigation.find_match') }}</p>
                <h1>{{ __('member_navigation.saved_profiles') }}</h1>
                <p>{{ __('saved_profiles.intro') }}</p>
            </div>
        </header>

        @if($errors->any())
            <div class="baham-alert baham-alert-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @if($bookmarks === null)
            <section class="profile-search-empty profile-search-no-results" role="alert">
                <h2>{{ __('saved_profiles.unavailable') }}</h2>
                <x-button variant="emerald" :href="route('discovery.saved-profiles', $filters)">{{ __('saved_profiles.try_again') }}</x-button>
            </section>
        @elseif($bookmarks->isEmpty())
            <section class="profile-search-empty profile-search-no-results">
                <span class="profile-search-no-results-icon" aria-hidden="true"><x-registration-icon name="sidebar-bookmark" /></span>
                <h2>{{ __('saved_profiles.empty') }}</h2>
                <p>{{ __('saved_profiles.empty_help') }}</p>
                <x-button variant="emerald" :href="route('discovery.search')"><x-registration-icon name="search" />{{ __('member_navigation.search_profiles') }}</x-button>
            </section>
        @else
            <div class="profile-search-results-toolbar">
                <p class="profile-search-count"><strong>{{ $bookmarks->total() }}</strong> {{ trans_choice('saved_profiles.count', $bookmarks->total()) }}</p>
                <div class="profile-search-results-controls">
                    <form class="saved-profile-sort" method="get" action="{{ route('discovery.saved-profiles') }}">
                        <input type="hidden" name="view" value="{{ $layout }}">
                        <label>{{ __('search_profiles.sort') }}
                            <select name="sort">
                                @foreach(['latest', 'oldest'] as $order)
                                    <option value="{{ $order }}" @selected($sort === $order)>{{ __('saved_profiles.'.$order) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <x-button variant="secondary" size="sm" type="submit">{{ __('saved_profiles.apply_sort') }}</x-button>
                    </form>
                    <nav class="profile-search-tabs" aria-label="{{ __('search_profiles.view') }}">
                        @foreach(['grid', 'list'] as $display)
                            <a href="{{ route('discovery.saved-profiles', array_replace($filters, ['view' => $display])) }}" @class(['is-active' => $layout === $display]) @if($layout === $display) aria-current="page" @endif>
                                <x-registration-icon :name="$display" />{{ __('search_profiles.'.$display) }}
                            </a>
                        @endforeach
                    </nav>
                </div>
            </div>

            <div @class(['profile-search-results', 'is-list' => $layout === 'list'])>
                @foreach($bookmarks as $bookmark)
                    @php($removeUrl = route('discovery.saved-profiles.destroy', ['bookmark' => $bookmark['id']] + $filters))
                    @if($bookmark['profile'])
                        <x-discovery-profile-card :result="$bookmark['profile']" :profile-url="route('discovery.search.profile', ['profileId' => $bookmark['profile']['id'], 'from' => 'saved-profiles'])" :remove-url="$removeUrl" :saved-at="$bookmark['saved_at']" />
                    @else
                        <article class="profile-search-card saved-profile-unavailable">
                            <div class="profile-search-card-media">
                                <div class="profile-search-placeholder" aria-hidden="true">
                                    <x-profile-icon name="user-round" />
                                    <span class="profile-search-placeholder-lock"><x-profile-icon name="lock" /></span>
                                </div>
                            </div>
                            <div class="profile-search-card-body">
                                <h2>{{ __('search_profiles.profile_unavailable') }}</h2>
                                <p>{{ __('saved_profiles.profile_unavailable') }}</p>
                            </div>
                            <div class="profile-search-card-actions"><x-remove-saved-profile :url="$removeUrl" /></div>
                        </article>
                    @endif
                @endforeach
            </div>

            @if($bookmarks->hasPages())
                <div class="profile-search-pagination-footer">
                    <p class="profile-search-range-summary">{{ __('search_profiles.showing_results', ['from' => $bookmarks->firstItem(), 'to' => $bookmarks->lastItem(), 'total' => $bookmarks->total()]) }}</p>
                    <x-discovery-pagination :results="$bookmarks" :label="__('member_navigation.saved_profiles')" />
                </div>
            @endif
        @endif
    </div>
</x-member-shell>
@endsection

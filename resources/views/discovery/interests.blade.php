@extends('layouts.app')
@section('title', __('search_profiles.interests').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.interests')" :show-heading="false">
    <div class="profile-search-page" data-pending-message="{{ __('search_profiles.pending_action') }}" data-dialog-close-label="{{ __('Cancel') }}">
        <header class="profile-search-heading">
            <span class="profile-search-emblem"><x-profile-icon name="heart" /></span>
            <div>
                <p class="eyebrow">{{ __('search_profiles.eyebrow') }}</p>
                <h1>{{ __('search_profiles.interests') }}</h1>
                <p>{{ __('interest_requests.intro') }}</p>
            </div>
        </header>

        <nav class="profile-search-tabs" aria-label="{{ __('interest_requests.navigation') }}">
            <a href="{{ route('discovery.interests') }}" aria-current="page" class="is-active">{{ __('search_profiles.interests') }}</a>
            <a href="{{ route('discovery.photo-requests') }}">{{ __('search_profiles.photo_requests') }}</a>
        </nav>

        <div class="interest-request-toolbar">
            <nav class="profile-search-tabs" aria-label="{{ __('interest_requests.direction') }}">
                @foreach(['all', 'received', 'sent'] as $tab)
                    <a href="{{ route('discovery.interests', ['direction' => $tab, 'status' => $status === 'all' ? null : $status]) }}"
                        @class(['is-active' => $direction === $tab]) @if($direction === $tab) aria-current="page" @endif>
                        {{ __('interest_requests.'.$tab) }}
                    </a>
                @endforeach
            </nav>
            <form class="interest-request-filter" method="get" action="{{ route('discovery.interests') }}">
                <input type="hidden" name="direction" value="{{ $direction }}">
                <label for="interest-request-status">{{ __('interest_requests.status') }}</label>
                <select id="interest-request-status" name="status">
                    @foreach(['all', 'pending', 'accepted', 'declined', 'withdrawn'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ __($option === 'all' ? 'interest_requests.all_statuses' : 'search_profiles.interest_'.$option) }}</option>
                    @endforeach
                </select>
                <x-button variant="secondary" size="sm" type="submit">{{ __('search_profiles.apply_filters') }}</x-button>
            </form>
        </div>

        @if($errors->any())
            <div class="baham-alert baham-alert-error" role="alert">
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if($requests === null)
            <section class="profile-search-empty profile-search-no-results" role="alert">
                <h2>{{ __('interest_requests.unavailable') }}</h2>
                <x-button variant="emerald" :href="route('discovery.interests', $filters)">{{ __('interest_requests.try_again') }}</x-button>
            </section>
        @elseif($requests->isEmpty())
            <section class="profile-search-empty profile-search-no-results">
                <span class="profile-search-no-results-icon"><x-profile-icon name="heart" /></span>
                <h2>{{ __('interest_requests.empty_'.$direction) }}</h2>
                @if($status !== 'all')
                    <x-button variant="secondary" :href="route('discovery.interests', ['direction' => $direction])">{{ __('interest_requests.clear_status') }}</x-button>
                @elseif($direction !== 'received')
                    <x-button variant="emerald" :href="route('discovery.search')">{{ __('member_navigation.search_profiles') }}</x-button>
                @endif
            </section>
        @else
            <ul class="interest-request-list" role="list">
                @foreach($requests as $item)
                    <li class="interest-request-row">
                        <span class="interest-request-icon" aria-hidden="true"><x-profile-icon name="heart" /></span>
                        <div class="interest-request-summary">
                            <div class="interest-request-meta">
                                <span>{{ __($item['outgoing'] ? 'search_profiles.outgoing' : 'search_profiles.incoming') }}</span>
                                @if($item['created_at'])
                                    @php($created = \Illuminate\Support\Carbon::parse($item['created_at'])->locale(app()->getLocale()))
                                    <time datetime="{{ $created->toIso8601String() }}">{{ $created->isoFormat('ll') }}</time>
                                @endif
                            </div>
                            <h2>{{ $item['profile_id'] ? ($item['name'] ?? __('search_profiles.private_member_label')) : __('search_profiles.profile_unavailable') }}</h2>
                        </div>
                        <div class="interest-request-actions">
                            <span class="interest-request-status" data-status="{{ $item['status'] }}">{{ __('search_profiles.interest_'.$item['status']) }}</span>
                            @if($item['profile_id'])
                                <x-button variant="secondary" size="sm" :href="route('discovery.search.profile', ['profileId' => $item['profile_id'], 'from' => 'interests'])">{{ __('search_profiles.view_profile') }}</x-button>
                            @endif
                            @if($item['status'] === 'pending')
                                @php($actions = $item['outgoing'] ? ['withdraw'] : ($item['profile_id'] ? ['accept', 'decline'] : []))
                                @foreach($actions as $action)
                                    <details class="profile-search-detail-action" data-enhance-dialog @if($action !== 'accept') data-dialog-focus-cancel @endif>
                                        <summary @class(['baham-button baham-button--sm baham-interactive', 'baham-button--emerald' => $action === 'accept', 'baham-button--outline-burgundy' => $action !== 'accept'])>{{ __('search_profiles.'.$action) }}</summary>
                                        <p>{{ __('interest_requests.confirm_'.$action) }}</p>
                                        <form method="post" action="{{ route('discovery.interests.update', ['id' => $item['id']] + $filters) }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="action" value="{{ $action }}">
                                            <x-button :variant="$action === 'accept' ? 'emerald' : 'burgundy'" type="submit">{{ __('search_profiles.'.$action) }}</x-button>
                                        </form>
                                    </details>
                                @endforeach
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            @if($requests->hasPages())
                <x-discovery-pagination :results="$requests" :label="__('search_profiles.interests')" />
            @endif
        @endif
    </div>
</x-member-shell>
@endsection

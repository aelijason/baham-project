@extends('layouts.app')
@inject('searchLabels', 'App\Modules\Discovery\SyntheticSearchLabels')
@section('title', __('search_profiles.saved_searches').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.saved_searches')" :show-heading="false">
    <div class="profile-search-page saved-searches-page" data-pending-message="{{ __('search_profiles.pending_action') }}">
        <header class="profile-search-heading saved-searches-heading">
            <span class="profile-search-emblem"><x-profile-icon name="book-marked" /></span>
            <div><p class="eyebrow">{{ __('search_profiles.eyebrow') }}</p><h1>{{ __('search_profiles.saved_searches') }}</h1><p>{{ __('search_profiles.saved_intro') }}</p></div>
            <x-button variant="gold" size="sm" :href="route('discovery.search')"><span aria-hidden="true">+</span> {{ __('search_profiles.new_search') }}</x-button>
        </header>
        @if($errors->any())<div class="notice" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="saved-searches-list">
            @forelse($searches as $saved)
                @php
                    $criteria = $saved->filters ?? [];
                    $summary = [];
                    if (filled($criteria['gender'] ?? null)) $summary[] = $searchLabels->value('gender', $criteria['gender']);
                    if (filled($criteria['age_min'] ?? null) || filled($criteria['age_max'] ?? null)) $summary[] = __('search_profiles.age_range').': '.($criteria['age_min'] ?? '18').' – '.($criteria['age_max'] ?? '80').' '.__('search_profiles.years');
                    foreach (['country', 'city', 'sect', 'education', 'profession'] as $field) {
                        $values = array_unique(array_filter(array_merge((array) ($criteria[$field.'_values'] ?? []), filled($criteria[$field] ?? null) ? [$criteria[$field]] : [])));
                        foreach ($values as $value) $summary[] = $searchLabels->value($field, $value);
                    }
                @endphp
                <article class="saved-search-card">
                    <span class="saved-search-icon"><x-profile-icon name="search" /></span>
                    <div class="saved-search-content"><h2>{{ $saved->name }}</h2><p>{{ $summary ? implode(' · ', $summary) : __('search_profiles.no_criteria') }}</p><span>{{ __('search_profiles.updated') }} {{ $saved->updated_at->translatedFormat('j M Y') }}</span></div>
                    <div class="saved-search-actions">
                        <x-button variant="secondary" size="sm" :href="route('discovery.search', array_merge($saved->filters, ['edit_saved' => $saved->id]))">{{ __('search_profiles.apply_saved') }}</x-button>
                        <details class="saved-search-rename" @if((string) old('_saved_id') === (string) $saved->id) open @endif><summary class="baham-button baham-button--secondary baham-button--sm baham-interactive">{{ __('search_profiles.rename') }}</summary><form method="post" action="{{ route('discovery.saved-searches.update', $saved->id) }}">@csrf @method('PUT')<label>{{ __('search_profiles.search_name') }}<input name="name" value="{{ (string) old('_saved_id') === (string) $saved->id ? old('name', $saved->name) : $saved->name }}" maxlength="100" required></label><x-button variant="emerald" size="sm" type="submit">{{ __('search_profiles.save_search') }}</x-button></form></details>
                        <form method="post" action="{{ route('discovery.saved-searches.destroy', $saved->id) }}">@csrf @method('DELETE')<button class="baham-button baham-button--outline-burgundy baham-button--sm baham-interactive" type="submit">{{ __('search_profiles.delete_search') }}</button></form>
                    </div>
                </article>
            @empty
                <div class="profile-search-empty"><p>{{ __('search_profiles.no_saved') }}</p><x-button variant="secondary" :href="route('discovery.search')">{{ __('search_profiles.new_search') }}</x-button></div>
            @endforelse
        </div>
        @if($searches->hasPages())<nav class="profile-search-pagination" aria-label="{{ __('search_profiles.saved_searches') }}">@if($searches->previousPageUrl())<a href="{{ $searches->previousPageUrl() }}">{{ __('discovery.previous') }}</a>@endif<span>{{ __('discovery.page', ['current' => $searches->currentPage(), 'last' => $searches->lastPage()]) }}</span>@if($searches->nextPageUrl())<a href="{{ $searches->nextPageUrl() }}">{{ __('discovery.next') }}</a>@endif</nav>@endif
    </div>
</x-member-shell>
@endsection

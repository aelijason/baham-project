@extends('layouts.app')
@section('title', __('discovery.title').' — Baham')
@section('content')
<section class="discovery-preview" aria-labelledby="discovery-title">
    <p class="eyebrow">{{ __('discovery.notice') }}</p>
    <h1 id="discovery-title">{{ __('discovery.title') }}</h1>
    <p>{{ __('discovery.intro') }}</p>
    <p><a class="text-link" href="{{ route('discovery.search') }}">{{ __('search_profiles.open_search') }}</a></p>
    <p><a class="text-link" href="{{ route('discovery.notifications') }}">{{ __('discovery.notifications') }}</a> · <a class="text-link" href="{{ route('discovery.blocked') }}">{{ __('discovery.blocked') }}</a></p>
    <p>{{ __('discovery.view_notice') }}</p>
    <form method="GET" action="{{ route('discovery.preview') }}" class="discovery-filters" aria-label="{{ __('discovery.search') }}">
        <div class="form-field"><label for="discovery-name">{{ __('discovery.name') }}</label><input id="discovery-name" name="name" maxlength="60" value="{{ $filters['name'] ?? '' }}"></div>
        <div class="form-field"><label for="discovery-min">{{ __('discovery.age_min') }}</label><input id="discovery-min" type="number" name="age_min" min="18" max="150" value="{{ $filters['age_min'] ?? '' }}"></div>
        <div class="form-field"><label for="discovery-max">{{ __('discovery.age_max') }}</label><input id="discovery-max" type="number" name="age_max" min="18" max="150" value="{{ $filters['age_max'] ?? '' }}"></div>
        <div><button class="button baham-interactive" type="submit">{{ __('discovery.apply') }}</button> <a class="text-link" href="{{ route('discovery.preview') }}">{{ __('discovery.clear') }}</a></div>
    </form>
    <p>{{ __('discovery.score_note') }}</p>
    @if($results->isEmpty())
        <div class="notice" role="status">{{ __('discovery.empty') }}</div>
    @else
        <div class="discovery-grid">
            @foreach($results as $result)
                <article class="discovery-card">
                    <p class="eyebrow">{{ __('discovery.score') }}: {{ $result['score'] }}%</p>
                    <h2>{{ $result['display_name'] }}</h2><p>{{ __('discovery.age') }}: {{ $result['age'] }}</p>
                    <h3>{{ __('discovery.factors') }}</h3>
                    <ul>@foreach($result['factors'] as $factor => $detail)<li>{{ __('discovery.'.$factor) }}: {{ $detail['matched'] ? __('discovery.matched') : __('discovery.not_matched') }}</li>@endforeach</ul>
                    <form method="POST" action="{{ route('discovery.example.open', $result['id']) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('discovery.open_example') }}</button></form>
                </article>
            @endforeach
        </div>
        <nav class="discovery-pages" aria-label="{{ __('discovery.title') }}">
            @if($results->previousPageUrl())<a href="{{ $results->previousPageUrl() }}">{{ __('discovery.previous') }}</a>@endif
            <span>{{ __('discovery.page', ['current' => $results->currentPage(), 'last' => $results->lastPage()]) }}</span>
            @if($results->nextPageUrl())<a href="{{ $results->nextPageUrl() }}">{{ __('discovery.next') }}</a>@endif
        </nav>
    @endif
    <p><a class="text-link" href="{{ route('member.home') }}">{{ __('discovery.back') }}</a></p>
</section>
@endsection

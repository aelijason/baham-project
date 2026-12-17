@extends('layouts.app')
@section('title', __('consent.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('consent.preview') }}</p>
    <h1>{{ __('consent.title') }}</h1>
    <p>{{ __('consent.notice') }}</p>
    @forelse($matches as $match)
        <div class="availability"><h2>{{ $match->display_name }}</h2><a class="button" href="{{ route('discovery.consent', $match->id) }}">{{ __('consent.title') }}</a></div>
    @empty
        <p>{{ __('consent.empty') }}</p>
    @endforelse
</section>
@endsection

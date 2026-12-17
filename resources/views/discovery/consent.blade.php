@extends('layouts.app')
@section('title', __('consent.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('consent.preview') }}</p>
    <h1>{{ __('consent.title') }}</h1>
    <p>{{ __('consent.notice') }}</p>
    @if($errors->any())<p role="alert">{{ __('consent.error') }}</p>@endif
    @foreach(['contact', 'photo'] as $kind)
        @php($allowed = (bool) ($consent->{'viewer_'.$kind} ?? false))
        <div class="availability">
            <h2>{{ __('consent.'.$kind) }}</h2>
            <p>{{ $allowed ? __('consent.allowed') : __('consent.denied') }}</p>
            <form method="POST" action="{{ route('discovery.consent.update', $match) }}">@csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <input type="hidden" name="allowed" value="{{ $allowed ? '0' : '1' }}">
                <button type="submit" class="button baham-interactive">{{ $allowed ? __('consent.withdraw') : __('consent.allow') }} — {{ __('consent.'.$kind) }}</button>
            </form>
        </div>
    @endforeach
</section>
@endsection

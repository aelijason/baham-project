@extends('layouts.app')
@section('title', __('boost_preview.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('boost_preview.preview') }}</p>
    <h1>{{ __('boost_preview.title') }}</h1>
    <p>{{ __('boost_preview.notice') }}</p>
    <p>{{ __('boost_preview.offer') }}</p>
    <p><a class="text-link" href="{{ route('direct-boost.history') }}">{{ __('boost_preview.history') }}</a></p>
    @if($errors->any())<p role="alert">{{ __('boost_preview.error') }}</p>@endif
    @if($fixture)
        <p>{{ __('boost_preview.active') }}: {{ \Illuminate\Support\Carbon::parse($fixture->expires_at)->toDateTimeString() }}</p>
    @endif
    <form method="POST" action="{{ route('direct-boost.simulate') }}">@csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <button type="submit" class="button baham-interactive">{{ __('boost_preview.simulate') }}</button>
    </form>
</section>
@endsection

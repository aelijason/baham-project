@extends('layouts.app')
@section('title', __('boost_preview.history').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('boost_preview.preview') }}</p>
    <h1>{{ __('boost_preview.history') }}</h1>
    <p>{{ __('boost_preview.history_notice') }}</p>
    @forelse($fixtures as $fixture)
        @php
            $start = \Illuminate\Support\Carbon::parse($fixture->starts_at);
            $end = \Illuminate\Support\Carbon::parse($fixture->expires_at);
            $status = $start->gt($checkedAt) ? 'upcoming' : ($end->gt($checkedAt) ? 'test_active' : 'expired');
        @endphp
        <div class="availability">
            <h2>{{ __('boost_preview.test_record', ['id' => $fixture->id]) }}</h2>
            <p>{{ __('boost_preview.status') }}: {{ __('boost_preview.'.$status) }}</p>
            <p>{{ __('boost_preview.starts') }}: {{ $start->utc()->format('Y-m-d H:i') }} UTC</p>
            <p>{{ __('boost_preview.ends') }}: {{ $end->utc()->format('Y-m-d H:i') }} UTC</p>
        </div>
    @empty
        <p>{{ __('boost_preview.empty') }}</p>
    @endforelse
    {{ $fixtures->links() }}
    <p><a class="text-link" href="{{ route('direct-boost.preview') }}">{{ __('boost_preview.back') }}</a></p>
</section>
@endsection

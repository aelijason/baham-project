@extends('layouts.app')
@section('title', __('assisted_preview.progress_title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('assisted_preview.preview') }}</p>
    <h1>{{ __('assisted_preview.progress_title') }}</h1>
    <p>{{ __('assisted_preview.progress_notice') }}</p>
    @forelse($assignments as $assignment)
        @php($request = $requests->get($assignment->client_fixture))
        @php($clientCounts = ($counts->get($assignment->client_fixture) ?? collect())->keyBy('status'))
        <div class="availability">
            <h2>{{ __('assisted_preview.'.$assignment->client_fixture) }} / {{ __('assisted_preview.'.$assignment->agent_fixture) }}</h2>
            @foreach(['pending', 'accepted', 'declined'] as $status)
                <p>{{ __('assisted_preview.'.$status) }}: {{ $clientCounts->get($status)->total ?? 0 }}</p>
            @endforeach
            @if($request)
                <p>{{ __('assisted_preview.change_pending') }}: {{ __('assisted_preview.'.$request->agent_fixture) }}</p>
                <form method="POST" action="{{ route('assisted-preview.clear') }}">@csrf<input type="hidden" name="client" value="{{ $assignment->client_fixture }}"><button class="button baham-interactive" type="submit">{{ __('assisted_preview.clear_change') }}</button></form>
            @else
                <form method="POST" action="{{ route('assisted-preview.change') }}">@csrf<input type="hidden" name="client" value="{{ $assignment->client_fixture }}"><button class="button baham-interactive" type="submit">{{ __('assisted_preview.simulate_change') }}</button></form>
            @endif
        </div>
    @empty <p>{{ __('assisted_preview.no_assignment') }}</p> @endforelse
    <p><a class="text-link" href="{{ route('assisted-preview.index') }}">{{ __('assisted_preview.title') }}</a></p>
</section>
@endsection

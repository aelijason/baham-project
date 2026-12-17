@extends('layouts.app')
@section('title', __('assisted_preview.proposals_title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('assisted_preview.preview') }}</p>
    <h1>{{ __('assisted_preview.proposals_title') }}</h1>
    <p>{{ __('assisted_preview.proposals_notice') }}</p>
    @forelse($assignments as $assignment)
        <div class="availability">
            <h2>{{ __('assisted_preview.'.$assignment->client_fixture) }} / {{ __('assisted_preview.'.$assignment->agent_fixture) }}</h2>
            @foreach(['candidate_a', 'candidate_b'] as $candidate)
                @php($key = $assignment->client_fixture.':'.$candidate)
                @php($allowed = (bool) ($consents->get($key)->allowed ?? false))
                @php($proposal = $proposals->get($key))
                <div class="notice">
                    <h3>{{ __('assisted_preview.'.$candidate) }}</h3>
                    <p>{{ $allowed ? __('assisted_preview.consent_yes') : __('assisted_preview.consent_no') }}</p>
                    <form method="POST" action="{{ route('assisted-preview.consent') }}">@csrf
                        <input type="hidden" name="client" value="{{ $assignment->client_fixture }}"><input type="hidden" name="candidate" value="{{ $candidate }}"><input type="hidden" name="allowed" value="{{ $allowed ? '0' : '1' }}">
                        <button type="submit" class="button baham-interactive">{{ $allowed ? __('assisted_preview.withdraw_consent') : __('assisted_preview.simulate_consent') }}</button>
                    </form>
                    @if($proposal)
                        <p>{{ __('assisted_preview.proposal_status') }}: {{ __('assisted_preview.'.$proposal->status) }}</p>
                        @if($allowed && $proposal->status === 'pending' && $proposal->agent_fixture === $assignment->agent_fixture)
                            <form method="POST" action="{{ route('assisted-preview.decision') }}">@csrf
                                <input type="hidden" name="client" value="{{ $assignment->client_fixture }}"><input type="hidden" name="candidate" value="{{ $candidate }}">
                                <button class="button baham-interactive" name="decision" value="accepted" type="submit">{{ __('assisted_preview.simulate_accept') }}</button>
                                <button class="button baham-interactive" name="decision" value="declined" type="submit">{{ __('assisted_preview.simulate_decline') }}</button>
                            </form>
                        @endif
                    @elseif($allowed)
                        <form method="POST" action="{{ route('assisted-preview.submit') }}">@csrf
                            <input type="hidden" name="client" value="{{ $assignment->client_fixture }}"><input type="hidden" name="candidate" value="{{ $candidate }}">
                            <button class="button baham-interactive" type="submit">{{ __('assisted_preview.simulate_submit') }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @empty
        <p>{{ __('assisted_preview.no_approved_assignment') }}</p>
    @endforelse
    <p><a class="text-link" href="{{ route('assisted-preview.index') }}">{{ __('assisted_preview.title') }}</a></p>
</section>
@endsection

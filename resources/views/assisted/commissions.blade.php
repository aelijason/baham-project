@extends('layouts.app')
@section('title', __('commission_preview.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('commission_preview.preview') }}</p><h1>{{ __('commission_preview.title') }}</h1>
    <p>{{ __('commission_preview.notice') }}</p>
    <p><a href="{{ route('withdrawal-preview.index') }}">{{ __('withdrawal_preview.title') }}</a></p>
    @if($errors->any())<div role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <h2>{{ __('commission_preview.new') }}</h2>
    @forelse($assignments as $assignment)
        <div class="availability"><h3>{{ __('assisted_preview.'.$assignment->client_fixture) }} / {{ __('assisted_preview.'.$assignment->agent_fixture) }}</h3>
            <form method="POST" action="{{ route('commission-preview.create') }}" class="account-form">@csrf
                <input type="hidden" name="client" value="{{ $assignment->client_fixture }}">
                <div class="form-field"><label for="milestone-{{ $assignment->client_fixture }}">{{ __('commission_preview.milestone') }}</label><select id="milestone-{{ $assignment->client_fixture }}" name="milestone"><option value="milestone_a">{{ __('commission_preview.milestone_a') }}</option><option value="milestone_b">{{ __('commission_preview.milestone_b') }}</option></select></div>
                <div class="form-field"><label for="amount-{{ $assignment->client_fixture }}">{{ __('commission_preview.amount') }}</label><input id="amount-{{ $assignment->client_fixture }}" name="amount" type="number" min="1" max="1000000000" required></div>
                <button type="submit" class="button baham-interactive">{{ __('commission_preview.create') }}</button>
            </form>
        </div>
    @empty <p>{{ __('commission_preview.no_assignment') }}</p> @endforelse
    <h2>{{ __('commission_preview.entries') }}</h2>
    @forelse($commissions as $entry)
        <div class="availability"><h3>{{ __('assisted_preview.'.$entry->client_fixture) }} / {{ __('commission_preview.'.$entry->milestone_fixture) }}</h3>
            <p>{{ __('assisted_preview.'.$entry->agent_fixture) }} · {{ $entry->amount }} {{ __('commission_preview.units') }} · {{ __('commission_preview.'.$entry->state) }}</p>
            @if($entry->state !== 'reversed')
                <form method="POST" action="{{ route('commission-preview.transition', $entry->id) }}">@csrf
                    @if($entry->state === 'pending')
                        <p>{{ __('commission_preview.test_conditions') }}</p>
                        <label><input type="checkbox" name="test_payment" value="1"> {{ __('commission_preview.test_payment') }}</label>
                        <label><input type="checkbox" name="test_work" value="1"> {{ __('commission_preview.test_work') }}</label>
                        <button class="button baham-interactive" name="state" value="cleared" type="submit">{{ __('commission_preview.simulate_clear') }}</button>
                    @endif
                    <button class="button baham-interactive" name="state" value="reversed" type="submit">{{ __('commission_preview.simulate_reverse') }}</button>
                </form>
            @endif
        </div>
    @empty <p>{{ __('commission_preview.empty') }}</p> @endforelse
    {{ $commissions->links() }}
</section>
@endsection

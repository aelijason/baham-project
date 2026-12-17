@extends('layouts.app')
@section('title', __('withdrawal_preview.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('commission_preview.preview') }}</p><h1>{{ __('withdrawal_preview.title') }}</h1>
    <p>{{ __('withdrawal_preview.notice') }}</p>
    <p><a href="{{ route('commission-preview.index') }}">{{ __('commission_preview.title') }}</a></p>
    @if($errors->any())<div role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @forelse($agents as $agent)
        <div class="availability"><h2>{{ __('assisted_preview.'.$agent->fixture) }}</h2>
            <p>{{ __('withdrawal_preview.available') }}: {{ $agent->available }} {{ __('commission_preview.units') }}</p>
            <form method="POST" action="{{ route('withdrawal-preview.create') }}" class="account-form">@csrf
                <input type="hidden" name="agent" value="{{ $agent->fixture }}"><input type="hidden" name="key" value="{{ $agent->key }}">
                <div class="form-field"><label for="amount-{{ $agent->fixture }}">{{ __('commission_preview.amount') }}</label><input id="amount-{{ $agent->fixture }}" name="amount" type="number" min="1" max="1000000000" required></div>
                <button class="button baham-interactive" type="submit">{{ __('withdrawal_preview.create') }}</button>
            </form>
        </div>
    @empty <p>{{ __('withdrawal_preview.no_agents') }}</p> @endforelse
    <h2>{{ __('withdrawal_preview.entries') }}</h2>
    @forelse($withdrawals as $entry)
        <div class="availability"><p>{{ __('assisted_preview.'.$entry->agent_fixture) }} · {{ $entry->amount }} {{ __('commission_preview.units') }} · {{ __('withdrawal_preview.'.$entry->state) }}</p>
            @if($entry->test_marker)<p>{{ __('withdrawal_preview.marker') }}: {{ $entry->test_marker }}</p>@endif
            @if($entry->state === 'pending')<form method="POST" action="{{ route('withdrawal-preview.transition', $entry->id) }}">@csrf
                <button class="button baham-interactive" name="state" value="approved">{{ __('withdrawal_preview.approve') }}</button>
                <button class="button baham-interactive" name="state" value="cancelled">{{ __('withdrawal_preview.cancel') }}</button>
            </form>@endif
            @if($entry->state === 'approved')<form method="POST" action="{{ route('withdrawal-preview.transition', $entry->id) }}">@csrf
                <button class="button baham-interactive" name="state" value="paid">{{ __('withdrawal_preview.simulate_paid') }}</button>
            </form>@endif
        </div>
    @empty <p>{{ __('withdrawal_preview.empty') }}</p> @endforelse
    {{ $withdrawals->links() }}
</section>
@endsection

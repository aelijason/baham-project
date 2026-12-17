@extends('layouts.app')
@section('title', __('bank_preview.member_title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('bank_preview.preview') }}</p>
    <h1>{{ __('bank_preview.member_title') }}</h1>
    <p>{{ __('bank_preview.notice') }}</p>
    <div class="availability">
        <h2>{{ __('bank_preview.planned_title') }}</h2>
        <p>{{ __('bank_preview.planned_price') }}</p>
        <p>{{ __('bank_preview.planned_deadline') }}</p>
        <p>{{ __('bank_preview.planned_refund') }}</p>
        <p>{{ __('bank_preview.planned_review') }}</p>
    </div>
    @if($order)
        <p>{{ __('bank_preview.reference') }}: <strong>{{ $order->reference }}</strong></p>
        <p>{{ __('bank_preview.amount') }}: 1234 TST</p>
        <div class="availability">
            <h2>{{ __('bank_preview.simulation_title') }}</h2>
            <p>{{ __('bank_preview.simulation_notice') }}</p>
            @foreach(['viewer', 'example'] as $person)
                @php($simulated = (bool) ($simulation->{$person.'_simulated'} ?? false))
                <p>{{ __('bank_preview.simulation_'.$person) }}: {{ $simulated ? __('bank_preview.simulated_paid') : __('bank_preview.simulated_unpaid') }}</p>
                <form method="POST" action="{{ route('bank-preview.simulate', $match) }}">@csrf
                    <input type="hidden" name="person" value="{{ $person }}">
                    <input type="hidden" name="value" value="{{ $simulated ? '0' : '1' }}">
                    <button class="button baham-interactive" type="submit">{{ $simulated ? __('bank_preview.simulate_reset') : __('bank_preview.simulate_paid') }} — {{ __('bank_preview.simulation_'.$person) }}</button>
                </form>
            @endforeach
            <p role="status">{{ ($simulation && $simulation->viewer_simulated && $simulation->example_simulated) ? __('bank_preview.simulated_both') : __('bank_preview.simulated_locked') }}</p>
        </div>
    @else
        <form method="POST" action="{{ route('bank-preview.create', $match) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('bank_preview.create') }}</button></form>
    @endif
</section>
@endsection

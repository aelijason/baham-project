@extends('layouts.app')
@section('title', __('member_payments.checkout_title').' — Baham')
@section('content')
<x-member-shell :title="__('member_payments.checkout_title')" :show-heading="false">
<div class="member-payments">
    <a class="text-link" href="{{ route('member.payments') }}"><span data-direction="back" aria-hidden="true">←</span> {{ __('member_payments.back') }}</a>
    <header class="settings-screen-heading"><span class="settings-heading-icon"><x-profile-icon name="award" /></span><div><p class="eyebrow">{{ __('member_payments.title') }}</p><h1>{{ __('member_payments.checkout_title') }}</h1><p>{{ __('member_payments.checkout_intro') }}</p></div></header>

    @if($open)
        <x-alert type="info">{{ __('member_payments.open_order_notice', ['reference' => $open->reference]) }} <a class="text-link" href="{{ route('member.payments.order', $open->reference) }}">{{ __('member_payments.open_order_link') }}</a></x-alert>
    @endif

    @if($errors->any())<x-alert type="error">{{ $errors->first() }}</x-alert>@endif

    <form method="POST" action="{{ route('member.payments.store') }}" class="payments-checkout">
        @csrf
        <fieldset class="payments-plan-grid">
            <legend class="sr-only">{{ __('member_payments.plan') }}</legend>
            @foreach($options as $plan => $durations)
                <section class="member-card payments-plan @if($selected === $plan) is-selected @endif" aria-labelledby="plan-{{ $plan }}">
                    <h2 id="plan-{{ $plan }}">{{ __('member_membership.'.$plan) }}</h2>
                    @if($current && $current->plan_code === $plan)<span class="settings-badge">{{ __('member_payments.current_plan') }}</span>@endif
                    <ul class="membership-features">@foreach(config('membership.plans.'.$plan.'.features', []) as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul>
                    <div class="payments-durations" role="group" aria-label="{{ __('member_payments.duration') }}">
                        @foreach($durations as $months => $minor)
                            <label class="payments-duration">
                                <input type="radio" name="selection" value="{{ $plan }}:{{ $months }}" required @checked(old('selection') === $plan.':'.$months || (! old('selection') && $selected === $plan && $loop->first))>
                                <span>{{ trans_choice('member_payments.months', $months, ['count' => $months]) }}</span>
                                <strong dir="ltr">PKR {{ \App\Modules\Billing\ManualPayments::formatMinor($minor) }}</strong>
                            </label>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </fieldset>
        <label class="payments-terms"><input type="checkbox" name="terms" value="1" required @checked(old('terms'))> <span>{{ __('member_payments.terms') }}</span></label>
        <x-button variant="gold" size="lg" type="submit" :disabled="(bool) $open" data-loading-label="{{ trans('member_payments.creating', [], 'en') }}" data-loading-label-ur="{{ trans('member_payments.creating', [], 'ur') }}">{{ __('member_payments.continue') }} <span data-direction="forward" aria-hidden="true">→</span></x-button>
    </form>
</div>
</x-member-shell>
@endsection

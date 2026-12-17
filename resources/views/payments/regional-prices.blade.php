@extends('layouts.app')
@section('title', ($admin ? __('regional_preview.admin_title') : __('regional_preview.member_title')).' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('regional_preview.preview') }}</p>
    <h1>{{ $admin ? __('regional_preview.admin_title') : __('regional_preview.member_title') }}</h1>
    <p>{{ __('regional_preview.notice') }}</p>
    @if($errors->any())<p role="alert">{{ __('regional_preview.invalid') }}</p>@endif
    @foreach(['example_a', 'example_b'] as $region)
        @php($price = $prices->firstWhere('region', $region))
        @php($discount = $discounts->get($region))
        @php($effectiveAmount = $price ? app(\App\Modules\Payments\SyntheticRegionalDiscount::class)->amount($price) : null)
        <div class="availability">
            <h2>{{ __('regional_preview.'.$region) }}</h2>
            @if($price)<p>{{ __('regional_preview.amount') }}: {{ $price->amount_minor }} {{ $price->currency }}</p>@else<p>{{ __('regional_preview.empty') }}</p>@endif
            @if($price && $effectiveAmount !== (int) $price->amount_minor)
                <p>{{ __('regional_preview.discounted') }}: {{ $effectiveAmount }} {{ $price->currency }}</p>
            @endif
            @if($admin)
                <form method="POST" action="{{ route('regional-preview.update') }}" class="account-form">@csrf
                    <input type="hidden" name="region" value="{{ $region }}">
                    <div class="form-field"><label for="amount-{{ $region }}">{{ __('regional_preview.amount') }}</label><input id="amount-{{ $region }}" type="number" name="amount" min="1" max="1000000000" required value="{{ $price->amount_minor ?? '' }}"></div>
                    <div class="form-field"><label for="currency-{{ $region }}">{{ __('regional_preview.currency') }}</label><select id="currency-{{ $region }}" name="currency"><option value="XTS" @selected(($price->currency ?? '') === 'XTS')>XTS</option><option value="ZZZ" @selected(($price->currency ?? '') === 'ZZZ')>ZZZ</option></select></div>
                    <button class="button baham-interactive" type="submit">{{ __('regional_preview.save') }} — {{ __('regional_preview.'.$region) }}</button>
                </form>
                @if($price)
                    <form method="POST" action="{{ route('regional-preview.discount') }}" class="account-form">@csrf
                        <h3>{{ __('regional_preview.discount') }}</h3>
                        @if($discount && $discount->kind === 'fixed' && ($discount->currency !== $price->currency || $discount->value > $price->amount_minor))
                            <p role="status">{{ __('regional_preview.discount_needs_update') }}</p>
                        @endif
                        <input type="hidden" name="region" value="{{ $region }}">
                        <div class="form-field"><label for="kind-{{ $region }}">{{ __('regional_preview.kind') }}</label><select id="kind-{{ $region }}" name="kind"><option value="percent" @selected(($discount->kind ?? '') === 'percent')>{{ __('regional_preview.percent') }}</option><option value="fixed" @selected(($discount->kind ?? '') === 'fixed')>{{ __('regional_preview.fixed') }}</option></select></div>
                        <div class="form-field"><label for="value-{{ $region }}">{{ __('regional_preview.value') }}</label><input id="value-{{ $region }}" type="number" name="value" min="1" max="1000000000" required value="{{ $discount->value ?? '' }}"></div>
                        <div class="form-field"><label for="enabled-{{ $region }}">{{ __('regional_preview.state') }}</label><select id="enabled-{{ $region }}" name="enabled"><option value="0" @selected(!($discount->enabled ?? false))>{{ __('regional_preview.off') }}</option><option value="1" @selected($discount->enabled ?? false)>{{ __('regional_preview.on') }}</option></select></div>
                        <p>{{ __('regional_preview.schedule_hint') }}</p>
                        <div class="form-field"><label for="start-{{ $region }}">{{ __('regional_preview.start') }}</label><input id="start-{{ $region }}" type="datetime-local" name="starts_at" value="{{ !empty($discount->starts_at) ? \Illuminate\Support\Carbon::parse($discount->starts_at)->format('Y-m-d\TH:i') : '' }}"></div>
                        <div class="form-field"><label for="end-{{ $region }}">{{ __('regional_preview.end') }}</label><input id="end-{{ $region }}" type="datetime-local" name="ends_at" value="{{ !empty($discount->ends_at) ? \Illuminate\Support\Carbon::parse($discount->ends_at)->format('Y-m-d\TH:i') : '' }}"></div>
                        <button class="button baham-interactive" type="submit">{{ __('regional_preview.save_discount') }} — {{ __('regional_preview.'.$region) }}</button>
                    </form>
                @endif
            @endif
        </div>
    @endforeach
</section>
@endsection

@extends('layouts.app')
@section('title', 'Membership — Baham')
@section('content')
<x-page-heading eyebrow="Explore at your own pace" title="Room for your search." intro="Digital membership plans for different ways of exploring. Prices are in Pakistani rupees." />
@inject('catalog', 'App\Modules\Billing\MembershipCatalog')
@php($money = fn ($minor) => 'PKR '.\App\Modules\Billing\ManualPayments::formatMinor((int) $minor))
@php($purchasable = \App\Modules\Billing\ManualPayments::available())
@if($purchasable)
<div class="preview-note"><span class="note-mark" aria-hidden="true">i</span><p><strong>How paid plans work.</strong> Choose a plan, send the payment directly to Baham and upload your receipt. Your plan starts once an administrator verifies the payment.</p></div>
@else
<div class="preview-note"><span class="note-mark" aria-hidden="true">i</span><p><strong>Purchases are not open yet.</strong> These are Baham's approved membership prices. You will be able to choose a plan once payments open.</p></div>
@endif
<div class="plans-grid" id="plans">
@foreach($catalog->publicPlans() as $plan)
<article class="plan {{ $plan['code'] === 'premium' ? 'plan-featured' : '' }}" aria-labelledby="plan-{{ $plan['code'] }}">
    <p class="eyebrow" id="plan-{{ $plan['code'] }}">{{ __('member_membership.'.$plan['code']) }}</p>
    <h2 class="plan-amount">@if($plan['monthly_minor'] > 0)<span dir="ltr">{{ $money($plan['monthly_minor']) }}</span> <small>/ month</small>@else Free @endif</h2>
    <p class="plan-price">@if(count($plan['durations']) > 1)Also: @foreach(array_slice($plan['durations'], 1, null, true) as $months => $total)<span class="plan-duration">{{ $months }} months <span dir="ltr">{{ $money($total) }}</span></span>@if(! $loop->last) · @endif @endforeach @elseif($plan['code'] === 'free')No payment needed @else One month, paid in advance. No auto-renewal. @endif</p>
    <ul>@foreach($plan['features'] as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul>
    @include('public.partials.plan-action', ['plan' => $plan['code']])
</article>
@endforeach
</div>
<div class="prose"><h2>Membership respects your choices.</h2><p>A subscription alone will not unlock private photos or contact information. Anonymous visitors are not intended to become identifiable through paid access.</p><h2>Introductions are a separate step.</h2><p>Pay-per-match introductions are planned separately from digital memberships. Pay-per-match introduction pricing, payment deadlines and refund terms will be confirmed before introductions are offered.</p><a class="text-link" href="{{ route('how-it-works') }}">Understand the planned introduction process</a></div>
@endsection

@extends('layouts.app')
@section('title', __('member_membership.title').' — Baham')
@section('content')
<x-member-shell :title="__('member_membership.title')" :show-heading="false">
<div class="member-membership">
    <header class="settings-screen-heading"><span class="settings-heading-icon"><x-profile-icon name="award" /></span><div><p class="eyebrow">{{ __('member.baham_account') }}</p><h1>{{ __('member_membership.title') }}</h1><p>{{ __('member_membership.intro') }}</p></div></header>
    <section class="member-card membership-summary" aria-labelledby="membership-current"><div><p class="eyebrow">{{ __('member_membership.current') }}</p><h2 id="membership-current">{{ $current ? __('member_membership.'.$current->plan_code) : __('member_membership.free') }}</h2><p>{{ $current ? __('member_membership.paid_explanation', ['date' => \Illuminate\Support\Carbon::parse($current->ends_at)->timezone('Asia/Karachi')->translatedFormat('d M Y')]) : __('member_membership.free_explanation') }}</p></div><span class="settings-badge">{{ __('member_membership.active') }}</span></section>
    <p class="settings-info">{{ __($canPay ? 'member_membership.manual_payment_notice' : 'member_membership.availability_notice') }}@if($canPay) <x-button variant="emerald" size="sm" :href="route('member.payments.checkout')">{{ __('member_membership.buy_or_renew') }}</x-button>@endif</p>
    <nav class="settings-tabbar membership-tabs" aria-label="{{ __('member_membership.title') }}">
        @foreach(['overview', 'plans', 'benefits', 'compare', 'history'] as $name)
            <a href="{{ route('member.membership', ['tab' => $name]) }}" @if($tab === $name) aria-current="page" @endif>{{ __('member_membership.tabs.'.$name) }}</a>
        @endforeach
    </nav>
    @if($tab === 'overview')
        <div class="membership-overview">
            <section class="member-card"><h2>{{ __('member_membership.tabs.benefits') }}</h2><ul class="membership-features">@foreach($plans['free']['features'] as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul><x-button variant="secondary" :href="route('member.membership', ['tab' => 'benefits'])">{{ __('member_membership.view_benefits') }}</x-button></section>
            <section class="member-card"><h2>{{ __('member_membership.tabs.plans') }}</h2><p>{{ __('member_membership.plans_explanation') }}</p><x-button variant="secondary" :href="route('member.membership', ['tab' => 'plans'])">{{ __('member_membership.compare_plans') }}</x-button></section>
        </div>
    @elseif($tab === 'plans')
        <div class="membership-plan-grid">@foreach($plans as $key => $plan)
            <details class="member-card membership-plan" open><summary><span><strong>{{ __('member_membership.'.$key) }}</strong><span class="membership-price">{{ __('member_membership.price', ['amount' => number_format($plan['monthly_pkr'])]) }}</span></span><span class="membership-plan-summary-status">{{ $key === 'free' ? __('member_membership.current_plan') : __('member_membership.planned_plan') }}</span></summary><div class="membership-plan-content"><ul class="membership-features">@foreach($plan['features'] as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul></div></details>
        @endforeach</div>
        <p class="settings-info">{{ __('member_membership.premium_durations') }} @foreach($durations as $months => $price){{ __($months === 1 ? 'member_membership.one_month_price' : 'member_membership.duration_price', ['months' => $months, 'price' => number_format($price)]) }}@unless($loop->last) · @endunless @endforeach</p>
    @elseif($tab === 'benefits')
        <section class="member-card"><h2>{{ __('member_membership.current_benefits') }}</h2><ul class="membership-features">@foreach($plans['free']['features'] as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul><p>{{ __('member_membership.privacy_notice') }}</p></section>
    @elseif($tab === 'compare')
        <section class="member-card"><h2>{{ __('member_membership.compare_plans') }}</h2><div class="membership-table-scroll"><table class="membership-comparison"><thead><tr><th scope="col">{{ __('member_membership.feature') }}</th>@foreach($plans as $key => $plan)<th scope="col">{{ __('member_membership.'.$key) }}</th>@endforeach</tr></thead><tbody>@foreach(array_keys(__('member_membership.features')) as $feature)<tr><th scope="row">{{ __('member_membership.features.'.$feature) }}</th>@foreach($plans as $plan)<td class="membership-comparison-status">@if(in_array($feature, $plan['features'], true))<x-profile-icon name="check" /><span class="sr-only">{{ __('member_membership.included') }}</span>@else<span aria-hidden="true">—</span><span class="sr-only">{{ __('member_membership.not_included') }}</span>@endif</td>@endforeach</tr>@endforeach</tbody></table></div><p>{{ __('member_membership.separate_services') }}</p></section>
    @else
        <section class="member-card"><h2>{{ __('member_membership.tabs.history') }}</h2>@if($canPay)<p>{{ __('member_membership.history_in_payments') }}</p><x-button variant="secondary" :href="route('member.payments')">{{ __('member_navigation.payments_transactions') }}</x-button>@else<p>{{ __('member_membership.empty_history') }}</p>@endif</section>
    @endif
</div>
</x-member-shell>
@endsection

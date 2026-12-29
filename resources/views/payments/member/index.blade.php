@extends('layouts.app')
@section('title', __('member_payments.title').' — Baham')
@section('content')
@php($money = fn ($minor) => 'PKR '.\App\Modules\Billing\ManualPayments::formatMinor((int) $minor))
@php($isList = in_array($tab, ['all', 'pending'], true))
@php($chipKeys = ['q', 'service', 'status', 'method', 'from', 'to', 'min', 'max'])
@php($activeChips = array_intersect_key($filters, array_flip($chipKeys)))
<x-member-shell :title="__('member_payments.title')" :show-heading="false">
<div class="member-payments">
    <header class="settings-screen-heading"><span class="settings-heading-icon"><x-profile-icon name="wallet" /></span><div><p class="eyebrow">{{ __('member_payments.eyebrow') }}</p><h1>{{ __('member_payments.title') }}</h1><p>{{ __('member_payments.intro') }}</p></div></header>

    <nav class="settings-tabbar payments-tabs" aria-label="{{ __('member_payments.title') }}">
        @foreach(\App\Modules\Billing\Http\MemberPaymentController::TABS as $name)
            <a href="{{ route('member.payments', ['tab' => $name]) }}" @if($tab === $name) aria-current="page" @endif>{{ __('member_payments.tabs.'.$name) }}@if($name === 'pending' && $stats['pending']) <span class="member-notification-badge">{{ $stats['pending'] }}</span>@endif</a>
        @endforeach
    </nav>

    @if($loadError)
        <section class="member-card payments-empty" role="alert">
            <x-profile-icon name="flag" />
            <h2>{{ __('member_payments.load_error_title') }}</h2>
            <p>{{ __('member_payments.load_error_body') }}</p>
            <x-button variant="emerald" :href="request()->fullUrl()">{{ __('member_payments.retry') }}</x-button>
        </section>
    @else
        <div class="payments-stats">
            <section class="member-card payments-stat"><x-profile-icon name="coins" /><div><h2>{{ __('member_payments.stats.paid') }}</h2><strong dir="ltr">{{ $money($stats['paid']) }}</strong><p>{{ __('member_payments.paid_note') }}</p></div></section>
            <section class="member-card payments-stat"><x-profile-icon name="check" /><div><h2>{{ __('member_payments.stats.successful') }}</h2><strong>{{ number_format($stats['successful']) }}</strong></div></section>
            <section class="member-card payments-stat"><x-profile-icon name="clock" /><div><h2>{{ __('member_payments.stats.pending') }}</h2><strong>{{ number_format($stats['pending']) }}</strong></div></section>
            <section class="member-card payments-stat"><x-profile-icon name="wallet" /><div><h2>{{ __('member_payments.stats.refunded') }}</h2><strong dir="ltr">{{ $money($stats['refunded']) }}</strong>@if(! $stats['refunded'])<p>{{ __('member_payments.refunded_note') }}</p>@endif</div></section>
            <section class="member-card payments-stat"><x-profile-icon name="gem" /><div><h2>{{ __('member_payments.stats.net') }}</h2><strong dir="ltr">{{ $money($stats['net']) }}</strong><p>{{ __('member_payments.net_note') }}</p></div></section>
        </div>

        @if($tab === 'overview')
            <p class="settings-info">{{ __('member_payments.how_it_works') }}</p>

            <section class="payments-overview-plans" id="payments-plans" aria-labelledby="payments-plans-heading">
                <h2 id="payments-plans-heading">{{ __('member_payments.plans_heading') }}</h2>
                <p class="payments-subtle">{{ __('member_payments.plans_intro') }}</p>
                @if($open)
                    <x-alert type="info">{{ __('member_payments.open_order_notice', ['reference' => $open->reference]) }} <a class="text-link" href="{{ route('member.payments.order', $open->reference) }}">{{ __('member_payments.open_order_link') }}</a></x-alert>
                @endif
                <div class="payments-plan-grid">
                    @forelse($plans as $plan => $durations)
                        <article class="member-card payments-plan @if($current && $current->plan_code === $plan) is-selected @endif" aria-labelledby="overview-plan-{{ $plan }}">
                            <h3 id="overview-plan-{{ $plan }}">{{ __('member_membership.'.$plan) }}</h3>
                            @if($current && $current->plan_code === $plan)<span class="settings-badge">{{ __('member_payments.current_plan') }}</span>@endif
                            <p class="payments-plan-price"><strong dir="ltr">{{ $money(reset($durations)) }}</strong> <span>{{ __('member_payments.per_month') }}</span></p>
                            @if(count($durations) > 1)<p class="payments-subtle">{{ __('member_payments.more_durations', ['months' => implode(', ', array_keys($durations))]) }}</p>@endif
                            <ul class="membership-features">@foreach(config('membership.plans.'.$plan.'.features', []) as $feature)<li>{{ __('member_membership.features.'.$feature) }}</li>@endforeach</ul>
                            <x-button variant="gold" :href="route('member.payments.checkout', ['plan' => $plan])">{{ __('member_payments.choose_named', ['plan' => __('member_membership.'.$plan)]) }} <span data-direction="forward" aria-hidden="true">→</span></x-button>
                        </article>
                    @empty
                        <p>{{ __('member_payments.no_plans') }}</p>
                    @endforelse
                </div>
            </section>
            <section class="payments-quick" aria-labelledby="payments-quick-heading">
                <h2 id="payments-quick-heading">{{ __('member_payments.quick_actions') }}</h2>
                <div class="payments-quick-grid">
                    <article class="member-card payments-quick-card"><x-profile-icon name="award" /><div><h3>{{ __('member_payments.buy_membership') }}</h3><p>{{ __('member_payments.buy_membership_help') }}</p><p class="payments-subtle">{{ __('member_payments.current_plan') }}: {{ $current ? __('member_membership.'.$current->plan_code) : __('member_payments.free_plan') }}@if($current) · {{ __('member_payments.active_until', ['date' => \Illuminate\Support\Carbon::parse($current->ends_at)->timezone('Asia/Karachi')->translatedFormat('d M Y')]) }}@endif</p></div><x-button variant="emerald" size="sm" :href="route('member.payments.checkout')">{{ __('member_payments.choose_plan') }} <span data-direction="forward" aria-hidden="true">→</span></x-button></article>
                    <article class="member-card payments-quick-card is-unavailable"><x-profile-icon name="lock" /><div><h3>{{ __('member_payments.unlock_contacts') }}</h3><p>{{ __('member_payments.not_available') }}</p></div></article>
                    <article class="member-card payments-quick-card is-unavailable"><x-profile-icon name="handshake" /><div><h3>{{ __('member_payments.personal_matchmaking') }}</h3><p>{{ __('member_payments.not_available') }}</p></div></article>
                </div>
            </section>

        @elseif($isList)
            <details class="member-card payments-filter-panel" data-filter-panel @if($activeChips) data-has-filters @endif open>
                <summary><x-profile-icon name="settings" /> {{ __('member_payments.filters.toggle') }}@if($activeChips) <span class="member-notification-badge">{{ count($activeChips) }}</span>@endif</summary>
                <form method="GET" action="{{ route('member.payments') }}" class="payments-filters" role="search">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="payments-field payments-field--search"><label for="filter-q">{{ __('member_payments.filters.search') }}</label><input id="filter-q" name="q" type="search" maxlength="64" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('member_payments.filters.search_placeholder') }}" autocomplete="off"></div>
                    <div class="payments-field"><label for="filter-service">{{ __('member_payments.filters.service') }}</label><select id="filter-service" name="service"><option value="">{{ __('member_payments.filters.all_services') }}</option>@foreach(\App\Modules\Billing\TransactionHistory::SERVICES as $service)<option value="{{ $service }}" @selected(($filters['service'] ?? '') === $service)>{{ __('member_payments.services.'.$service) }}</option>@endforeach</select></div>
                    <div class="payments-field"><label for="filter-status">{{ __('member_payments.filters.status') }}</label><select id="filter-status" name="status"><option value="">{{ __('member_payments.filters.all_statuses') }}</option>@foreach($tab === 'pending' ? \App\Modules\Billing\ManualPayments::OPEN_STATUSES : \App\Modules\Billing\TransactionHistory::STATUSES as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('member_payments.statuses.'.$status) }}</option>@endforeach</select></div>
                    <div class="payments-field"><label for="filter-method">{{ __('member_payments.filters.method') }}</label><select id="filter-method" name="method"><option value="">{{ __('member_payments.filters.all_methods') }}</option>@foreach((array) config('payments.methods') as $method)<option value="{{ $method }}" @selected(($filters['method'] ?? '') === $method)>{{ __('member_payments.methods.'.$method) }}</option>@endforeach</select></div>
                    <div class="payments-field"><label for="filter-from">{{ __('member_payments.filters.from') }}</label><input id="filter-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
                    <div class="payments-field"><label for="filter-to">{{ __('member_payments.filters.to') }}</label><input id="filter-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
                    <div class="payments-field"><label for="filter-min">{{ __('member_payments.filters.min') }}</label><input id="filter-min" name="min" type="number" min="0" step="1" inputmode="numeric" dir="ltr" value="{{ $filters['min'] ?? '' }}"></div>
                    <div class="payments-field"><label for="filter-max">{{ __('member_payments.filters.max') }}</label><input id="filter-max" name="max" type="number" min="0" step="1" inputmode="numeric" dir="ltr" value="{{ $filters['max'] ?? '' }}"></div>
                    <div class="payments-field"><label for="filter-sort">{{ __('member_payments.filters.sort') }}</label><select id="filter-sort" name="sort">@foreach(\App\Modules\Billing\TransactionHistory::SORTS as $sort)<option value="{{ $sort }}" @selected(($filters['sort'] ?? 'newest') === $sort)>{{ __('member_payments.filters.sorts.'.$sort) }}</option>@endforeach</select></div>
                    <div class="payments-field"><label for="filter-per-page">{{ __('member_payments.filters.per_page') }}</label><select id="filter-per-page" name="per_page">@foreach(\App\Modules\Billing\TransactionHistory::PER_PAGE as $size)<option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>@endforeach</select></div>
                    <div class="payments-filter-actions">
                        <x-button variant="emerald" size="sm" type="submit" data-loading-label="{{ trans('member_payments.filters.applying', [], 'en') }}" data-loading-label-ur="{{ trans('member_payments.filters.applying', [], 'ur') }}">{{ __('member_payments.filters.apply') }}</x-button>
                        <x-button variant="ghost" size="sm" :href="route('member.payments', ['tab' => $tab])">{{ __('member_payments.filters.reset') }}</x-button>
                    </div>
                </form>
            </details>

            @if($activeChips)
                <ul class="payments-chips" aria-label="{{ __('member_payments.filters.active') }}">
                    @foreach($activeChips as $key => $value)
                        @php($label = match ($key) {
                            'service' => __('member_payments.services.'.$value),
                            'status' => __('member_payments.statuses.'.$value),
                            'method' => __('member_payments.methods.'.$value),
                            'min', 'max' => __('member_payments.filters.chip_'.$key, ['value' => number_format((int) $value)]),
                            default => __('member_payments.filters.chip_'.$key, ['value' => $value]),
                        })
                        <li><a class="payments-chip" href="{{ route('member.payments', array_merge(['tab' => $tab], \Illuminate\Support\Arr::except($filters, [$key]))) }}" aria-label="{{ __('member_payments.filters.remove', ['filter' => $label]) }}"><span>{{ $label }}</span> <span aria-hidden="true">×</span></a></li>
                    @endforeach
                    <li><a class="text-link" href="{{ route('member.payments', ['tab' => $tab]) }}">{{ __('member_payments.filters.reset') }}</a></li>
                </ul>
            @endif

            <section class="member-card payments-history" aria-labelledby="payments-list-heading">
                <div class="payments-toolbar">
                    <div><h2 id="payments-list-heading">{{ __('member_payments.tabs.'.$tab) }}</h2><p class="payments-subtle" role="status">{{ trans_choice('member_payments.results', $orders->total(), ['count' => number_format($orders->total())]) }}</p></div>
                    @if($orders->total())<x-button variant="outline-gold" size="sm" :href="route('member.payments.export', array_merge(\Illuminate\Support\Arr::except($filters, ['per_page']), $tab === 'pending' ? ['tab' => 'pending'] : []))"><x-profile-icon name="download" /> {{ __('member_payments.export') }}</x-button>@endif
                </div>
                @if($orders->isEmpty())
                    <div class="payments-empty">
                        <x-profile-icon name="file-text" />
                        @if($activeChips)
                            <h3>{{ __('member_payments.no_results_title') }}</h3><p>{{ __('member_payments.no_results_body') }}</p>
                            <x-button variant="outline-gold" :href="route('member.payments', ['tab' => $tab])">{{ __('member_payments.filters.reset') }}</x-button>
                        @else
                            <h3>{{ __('member_payments.empty_title') }}</h3><p>{{ __('member_payments.empty_body') }}</p>
                            <x-button variant="outline-gold" :href="route('member.payments.checkout')">{{ __('member_payments.explore') }}</x-button>
                        @endif
                    </div>
                @else
                    @include('payments.member._transactions', ['rows' => $orders, 'caption' => __('member_payments.tabs.'.$tab)])
                    <div class="admin-pagination">{{ $orders->links() }}</div>
                @endif
            </section>
        @else
            <section class="member-card payments-history" aria-labelledby="payments-receipts-heading">
                <div class="payments-toolbar"><h2 id="payments-receipts-heading">{{ __('member_payments.tabs.receipts') }}</h2></div>
                @if($receiptRows->isEmpty())
                    <div class="payments-empty"><x-profile-icon name="file-text" /><h3>{{ __('member_payments.receipts_empty_title') }}</h3><p>{{ __('member_payments.receipts_empty_body') }}</p></div>
                @else
                    <div class="payments-table-wrap"><table class="admin-table payments-table">
                        <caption class="sr-only">{{ __('member_payments.tabs.receipts') }}</caption>
                        <thead><tr><th scope="col">{{ __('member_payments.receipt.number') }}</th><th scope="col">{{ __('member_payments.reference') }}</th><th scope="col">{{ __('member_payments.service') }}</th><th scope="col">{{ __('member_payments.receipt.issued') }}</th><th scope="col">{{ __('member_payments.amount') }}</th><th scope="col">{{ __('member_payments.actions') }}</th></tr></thead>
                        <tbody>
                        @foreach($receiptRows as $row)
                            <tr>
                                <td data-label="{{ __('member_payments.receipt.number') }}"><span dir="ltr">{{ $row->receipt_number }}</span></td>
                                <td data-label="{{ __('member_payments.reference') }}"><span dir="ltr">{{ $row->reference }}</span></td>
                                <td data-label="{{ __('member_payments.service') }}">{{ __('member_payments.plan_label', ['plan' => __('member_membership.'.$row->plan_code), 'months' => $row->duration_months]) }}</td>
                                <td data-label="{{ __('member_payments.receipt.issued') }}"><time datetime="{{ \Illuminate\Support\Carbon::parse($row->issued_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($row->issued_at)->timezone('Asia/Karachi')->translatedFormat('d M Y, h:i A') }}</time></td>
                                <td data-label="{{ __('member_payments.amount') }}"><span dir="ltr">{{ $money($row->total_minor) }}</span></td>
                                <td data-label="{{ __('member_payments.actions') }}"><span class="payments-row-actions">
                                    <x-button variant="outline-gold" size="xs" :href="route('member.payments.receipt', $row->reference)">{{ __('member_payments.receipt.download_short') }}</x-button>
                                    <x-button variant="secondary" size="xs" :href="route('member.payments.order', $row->reference)">{{ __('member_payments.view') }}</x-button>
                                </span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <div class="admin-pagination">{{ $receiptRows->links() }}</div>
                @endif
            </section>
        @endif
    @endif
</div>
</x-member-shell>
@endsection

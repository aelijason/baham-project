@extends('layouts.app')
@section('title', __('admin_payments.review_title', ['reference' => $order->reference]).' — Baham')
@section('content')
@php($karachi = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Karachi')->translatedFormat('d M Y, h:i A') : '—')
<x-admin-shell :title="__('admin_payments.review_title', ['reference' => $order->reference])">
    <a class="text-link" href="{{ route('admin.payments.index') }}"><span data-direction="back" aria-hidden="true">←</span> {{ __('admin_payments.back') }}</a>
    @if($errors->any())<x-alert type="error">{{ $errors->first() }}</x-alert>@endif
    <div class="payments-order-layout">
        <section class="member-card" aria-labelledby="review-details">
            <h2 id="review-details">{{ __('admin_payments.order') }} <span dir="ltr">{{ $order->reference }}</span> · <span class="payment-status payment-status--{{ $submission->status }}">{{ __('admin_payments.statuses.'.$submission->status) }}</span></h2>
            <dl class="payments-dl">
                <div><dt>{{ __('admin_payments.member') }}</dt><dd>@if($member)<a class="text-link" href="{{ route('admin.member', $member->id) }}">{{ $member->display_name ?: __('admin.member').' #'.$member->id }}</a> <span class="admin-email" dir="ltr">{{ $member->email }}</span>@else — @endif</dd></div>
                <div><dt>{{ __('admin_payments.service') }}</dt><dd>{{ __('member_payments.plan_label', ['plan' => __('member_membership.'.$order->plan_code), 'months' => $order->duration_months]) }}</dd></div>
                <div class="payments-total"><dt>{{ __('admin_payments.amount') }}</dt><dd dir="ltr">PKR {{ \App\Modules\Billing\ManualPayments::formatMinor((int) $order->total_minor) }}</dd></div>
                <div><dt>{{ __('admin_payments.attempt') }}</dt><dd>#{{ $submission->attempt }} · <bdi>{{ $karachi($submission->submitted_at) }}</bdi></dd></div>
                <div><dt>{{ __('admin_payments.method') }}</dt><dd>{{ __('member_payments.methods.'.$submission->method) }}</dd></div>
                <div><dt>{{ __('admin_payments.paid_to') }}</dt><dd>@if(!empty($account['account_title']) || !empty($account['account_number']))<bdi>{{ $account['account_title'] ?? '—' }}</bdi>@if(!empty($account['bank_name'])) · <bdi>{{ $account['bank_name'] }}</bdi>@endif · <span class="payments-code" dir="ltr">{{ $account['account_number'] ?? '' }}</span>@if(!empty($account['iban'])) · <span dir="ltr">{{ $account['iban'] }}</span>@endif @else {{ __('admin_payments.no_account_chosen') }} @endif</dd></div>
                <div><dt>{{ __('admin_payments.transaction_id') }}</dt><dd><strong dir="ltr">{{ $submission->transaction_id }}</strong></dd></div>
                <div><dt>{{ __('admin_payments.sender') }}</dt><dd><bdi>{{ $sender ?? __('admin_payments.not_provided') }}</bdi></dd></div>
                @if($submission->rejection_reason)<div><dt>{{ __('admin_payments.reason') }}</dt><dd class="payments-dd-text" dir="auto">{{ $submission->rejection_reason }}</dd></div>@endif
            </dl>
        </section>
        <section class="member-card payments-proof" aria-labelledby="review-proof">
            <h2 id="review-proof">{{ __('admin_payments.proof') }}</h2>
            @if($submission->proof_type === 'pdf')
                <p>{{ __('admin_payments.proof_pdf') }}</p>
                <x-button variant="outline-gold" size="sm" :href="route('admin.payments.proof', $submission->id)"><x-profile-icon name="download" /> {{ __('admin_payments.download_proof') }}</x-button>
            @else
                <a href="{{ route('admin.payments.proof', $submission->id) }}" target="_blank" rel="noopener"><img src="{{ route('admin.payments.proof', $submission->id) }}" alt="{{ __('admin_payments.proof') }}" loading="lazy"></a>
            @endif
        </section>
    </div>

    @if($submission->status === 'under_review')
    <section class="member-card payments-decision" aria-labelledby="review-decision">
        <h2 id="review-decision">{{ __('admin_payments.decision') }}</h2>
        <details class="payments-decision-step" @error('funds_confirmed') open @enderror>
            <summary class="baham-button baham-button--emerald baham-button--md baham-interactive">{{ __('admin_payments.approve') }}</summary>
            <form method="POST" action="{{ route('admin.payments.approve', $submission->id) }}">
                @csrf
                <label class="payments-terms"><input type="checkbox" name="funds_confirmed" value="1" required> <span>{{ __('admin_payments.confirm_funds') }}</span></label>
                <x-field-error name="funds_confirmed" />
                <x-button variant="emerald" type="submit" data-loading-label="{{ trans('admin_payments.confirm_approve', [], 'en') }}…" data-loading-label-ur="{{ trans('admin_payments.confirm_approve', [], 'ur') }}…">{{ __('admin_payments.confirm_approve') }}</x-button>
            </form>
        </details>
        <details class="payments-decision-step" @error('reason') open @enderror>
            <summary class="baham-button baham-button--outline-burgundy baham-button--md baham-interactive">{{ __('admin_payments.reject') }}</summary>
            <form method="POST" action="{{ route('admin.payments.reject', $submission->id) }}">
                @csrf
                <div class="payments-field"><label for="reason">{{ __('admin_payments.reason') }}</label><textarea id="reason" name="reason" rows="3" minlength="5" maxlength="1000" required>{{ old('reason') }}</textarea><x-field-error name="reason" /></div>
                <x-button variant="danger" type="submit" data-loading-label="{{ trans('admin_payments.confirm_reject', [], 'en') }}…" data-loading-label-ur="{{ trans('admin_payments.confirm_reject', [], 'ur') }}…">{{ __('admin_payments.confirm_reject') }}</x-button>
            </form>
        </details>
    </section>
    @endif

    <section class="member-card" aria-labelledby="review-history">
        <h2 id="review-history">{{ __('admin_payments.history') }}</h2>
        <div class="admin-table-wrap" tabindex="0" role="region" aria-label="{{ __('admin_payments.history') }}"><table class="admin-table payments-table">
            <thead><tr><th scope="col">{{ __('admin_payments.attempt') }}</th><th scope="col">{{ __('admin_payments.submitted') }}</th><th scope="col">{{ __('admin_payments.method') }}</th><th scope="col">{{ __('admin_payments.transaction_id') }}</th><th scope="col">{{ __('admin_payments.status') }}</th><th scope="col">{{ __('admin_payments.reviewed_by') }}</th></tr></thead>
            <tbody>@foreach($history as $item)
                <tr @if($item->id === $submission->id) aria-current="true" @endif><td data-label="{{ __('admin_payments.attempt') }}"><a class="text-link" href="{{ route('admin.payments.show', $item->id) }}">#{{ $item->attempt }}</a></td><td data-label="{{ __('admin_payments.submitted') }}">{{ $karachi($item->submitted_at) }}</td><td data-label="{{ __('admin_payments.method') }}">{{ __('member_payments.methods.'.$item->method) }}</td><td data-label="{{ __('admin_payments.transaction_id') }}"><span dir="ltr">{{ $item->transaction_id }}</span></td><td data-label="{{ __('admin_payments.status') }}"><span class="payments-cell-stack"><span class="payment-status payment-status--{{ $item->status }}">{{ __('admin_payments.statuses.'.$item->status) }}</span>@if($item->rejection_reason)<small dir="auto">{{ $item->rejection_reason }}</small>@endif</span></td><td data-label="{{ __('admin_payments.reviewed_by') }}"><span class="payments-cell-stack"><span dir="ltr">{{ $item->reviewer ?? '—' }}</span>@if($item->reviewed_at)<small>{{ $karachi($item->reviewed_at) }}</small>@endif</span></td></tr>
            @endforeach</tbody>
        </table></div>
    </section>
</x-admin-shell>
@endsection

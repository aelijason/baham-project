@extends('layouts.app')
@section('title', __('member_payments.order_title', ['reference' => $order->reference]).' — Baham')
@section('content')
@php($money = fn ($minor) => 'PKR '.\App\Modules\Billing\ManualPayments::formatMinor((int) $minor))
@php($karachi = fn ($value) => \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Karachi')->translatedFormat('d M Y, h:i A'))
@php($latest = $submissions->first())
<x-member-shell :title="__('member_payments.order_title', ['reference' => $order->reference])" :show-heading="false">
<div class="member-payments">
    <a class="text-link" href="{{ route('member.payments') }}"><span data-direction="back" aria-hidden="true">←</span> {{ __('member_payments.back') }}</a>
    <header class="settings-screen-heading payments-order-heading"><span class="settings-heading-icon"><x-profile-icon name="wallet" /></span><div><p class="eyebrow">{{ __('member_payments.title') }}</p><h1>{{ __('member_payments.order_title', ['reference' => '']) }}<span dir="ltr">{{ $order->reference }}</span></h1><p>@include('payments.member._status', ['status' => $order->status])</p></div></header>

    @if($errors->any())<x-alert type="error">{{ $errors->first() }}</x-alert>@endif
    <x-alert :type="match ($order->status) { 'successful' => 'success', 'rejected' => 'error', 'cancelled', 'expired' => 'warning', default => 'info' }">{{ $order->status === 'pending_payment' && $accounts->isEmpty() ? __('member_payments.pay_without_listed_accounts') : __('member_payments.status_messages.'.$order->status) }}</x-alert>
    @if($order->status === 'rejected' && $latest?->rejection_reason)
        <section class="member-card payments-reason"><h2>{{ __('member_payments.reason') }}</h2><p dir="auto">{{ $latest->rejection_reason }}</p></section>
    @endif

    <div class="payments-order-layout">
        <section class="member-card payments-summary" aria-labelledby="order-summary">
            <h2 id="order-summary">{{ __('member_payments.summary') }}</h2>
            <dl class="payments-dl">
                <div><dt>{{ __('member_payments.service') }}</dt><dd>{{ __('member_payments.plan_label', ['plan' => __('member_membership.'.$order->plan_code), 'months' => $order->duration_months]) }}</dd></div>
                <div><dt>{{ __('member_payments.reference') }}</dt><dd><span dir="ltr" data-copy-source="order-ref">{{ $order->reference }}</span> <button class="baham-button baham-button--ghost baham-button--xs baham-interactive" type="button" data-copy="order-ref" data-copied-label="{{ __('member_payments.copied') }}" data-copy-failed="{{ __('member_payments.copy_failed') }}">{{ __('member_payments.copy') }}</button></dd></div>
                @if($latest)<div><dt>{{ __('member_payments.transaction_id') }}</dt><dd><span dir="ltr" data-copy-source="txn-id">{{ $latest->transaction_id }}</span> <button class="baham-button baham-button--ghost baham-button--xs baham-interactive" type="button" data-copy="txn-id" data-copied-label="{{ __('member_payments.copied') }}" data-copy-failed="{{ __('member_payments.copy_failed') }}">{{ __('member_payments.copy') }}</button></dd></div>
                <div><dt>{{ __('member_payments.method') }}</dt><dd>{{ __('member_payments.methods.'.$latest->method) }}</dd></div>@endif
                @if($receipt)<div><dt>{{ __('member_payments.receipt.number') }}</dt><dd dir="ltr">{{ $receipt->receipt_number }}</dd></div>@endif
                <div><dt>{{ __('member_payments.package_price') }}</dt><dd dir="ltr">{{ $money($order->amount_minor) }}</dd></div>
                <div><dt>{{ __('member_payments.discount') }}</dt><dd dir="ltr">− {{ $money($order->discount_minor) }}</dd></div>
                <div class="payments-total"><dt>{{ __('member_payments.total_payable') }}</dt><dd dir="ltr">{{ $money($order->total_minor) }}</dd></div>
                <div><dt>{{ __('member_payments.created') }}</dt><dd>{{ $karachi($order->created_at) }}</dd></div>
                @if(in_array($order->status, ['pending_payment', 'rejected'], true) && $order->expires_at)<div><dt>{{ __('member_payments.pay_by') }}</dt><dd>{{ $karachi($order->expires_at) }}</dd></div>@endif
            </dl>
            <p class="payments-live" role="status" aria-live="polite" data-copy-status></p>
            @if($order->status === 'pending_payment')
                <form method="POST" action="{{ route('member.payments.cancel', $order->reference) }}" data-confirm-submit="{{ __('member_payments.cancel_confirm') }}">@csrf<x-button variant="outline-burgundy" size="sm" type="submit">{{ __('member_payments.cancel_order') }}</x-button></form>
            @elseif(in_array($order->status, ['cancelled', 'expired'], true))
                <x-button variant="emerald" size="sm" :href="route('member.payments.checkout', ['plan' => $order->plan_code])">{{ __('member_payments.start_new') }}</x-button>
            @endif
        </section>

        @if(in_array($order->status, ['pending_payment', 'rejected'], true))
        <div class="payments-pay">
            @if($accounts->isEmpty())
            <section class="member-card" aria-labelledby="pay-accounts">
                <h2 id="pay-accounts">{{ __('member_payments.how_to_pay') }}</h2>
                <p>{{ __('member_payments.accounts_help', ['reference' => $order->reference]) }}</p>
                <p class="settings-info">{{ __('member_payments.no_accounts') }}</p>
            </section>
            @endif

            {{-- The member can always send their payment details; the admin checks them before anything is activated. --}}
            <section class="member-card" aria-labelledby="proof-form">
                <h2 id="proof-form">{{ __('member_payments.proof_title') }}</h2>
                <form method="POST" action="{{ route('member.payments.submit', $order->reference) }}" enctype="multipart/form-data" class="payments-form">
                    @csrf
                    @if($accounts->isNotEmpty())
                    <fieldset aria-describedby="paid_to_help"><legend>{{ __('member_payments.paid_to') }}</legend>
                        <p id="paid_to_help" class="payments-subtle">{{ __('member_payments.accounts_help', ['reference' => $order->reference]) }}</p>
                        @foreach($accounts as $account)
                            <label class="payments-choice"><input type="radio" name="payment_account_id" value="{{ $account->id }}" required @checked((int) old('payment_account_id') === $account->id || ($accounts->count() === 1 && ! old('payment_account_id')))> <span class="payments-choice-text"><span>{{ __('member_payments.methods.'.$account->method) }} · <bdi>{{ $account->account_title }}</bdi> · <span class="payments-code" dir="ltr">{{ $account->account_number }}</span></span>@if($account->bank_name || $account->iban)<small>@if($account->bank_name)<bdi>{{ $account->bank_name }}</bdi>@endif @if($account->bank_name && $account->iban) · @endif @if($account->iban){{ __('member_payments.iban') }}: <span class="payments-code" dir="ltr">{{ $account->iban }}</span>@endif</small>@endif @if($account->instructions)<small class="payments-instructions" dir="auto">{{ $account->instructions }}</small>@endif</span></label>
                        @endforeach
                        <x-field-error name="payment_account_id" />
                    </fieldset>
                    @else
                    <div class="payments-field"><label for="method">{{ __('member_payments.paid_with') }}</label><select id="method" name="method" required @error('method') aria-invalid="true" @enderror><option value="">{{ __('member_payments.choose_method') }}</option>@foreach((array) config('payments.methods') as $method)<option value="{{ $method }}" @selected(old('method') === $method)>{{ __('member_payments.methods.'.$method) }}</option>@endforeach</select><x-field-error name="method" /><x-field-error name="payment_account_id" /></div>
                    @endif
                    <div class="payments-field"><label for="transaction_id">{{ __('member_payments.transaction_id') }}</label><input id="transaction_id" name="transaction_id" dir="ltr" maxlength="64" autocomplete="off" required value="{{ old('transaction_id') }}" aria-describedby="transaction_id_help" @error('transaction_id') aria-invalid="true" @enderror><p id="transaction_id_help">{{ __('member_payments.transaction_id_help') }}</p><x-field-error name="transaction_id" /></div>
                    <div class="payments-field"><label for="sender">{{ __('member_payments.sender') }}</label><input id="sender" name="sender" maxlength="120" autocomplete="off" value="{{ old('sender') }}" @error('sender') aria-invalid="true" @enderror><x-field-error name="sender" /></div>
                    <div class="payments-field"><label for="proof">{{ __('member_payments.proof') }}</label><input id="proof" name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" data-max-bytes="{{ (int) config('payments.proof_max_kilobytes') * 1024 }}" data-too-large="{{ __('member_payments.proof_invalid') }}" required aria-describedby="proof_help" @error('proof') aria-invalid="true" @enderror><p id="proof_help">{{ __('member_payments.proof_help') }}</p><x-field-error name="proof" /></div>
                    <x-button variant="gold" size="lg" type="submit" data-loading-label="{{ trans('member_payments.submitting', [], 'en') }}" data-loading-label-ur="{{ trans('member_payments.submitting', [], 'ur') }}">{{ __('member_payments.submit_proof') }}</x-button>
                </form>
            </section>
        </div>
        @else
        <div class="payments-pay">
            @if($receipt)
            <section class="member-card payments-receipt-card" aria-labelledby="receipt-heading">
                <h2 id="receipt-heading">{{ __('member_payments.receipt.number') }}: <span dir="ltr">{{ $receipt->receipt_number }}</span></h2>
                <p>{{ __('member_payments.receipt.issued') }}: {{ $karachi($receipt->issued_at) }}</p>
                <div class="payments-row-actions">
                    <x-button variant="gold" size="sm" :href="route('member.payments.receipt', $order->reference)"><x-profile-icon name="download" /> {{ __('member_payments.receipt.download') }}</x-button>
                    <form method="POST" action="{{ route('member.payments.receipt.email', $order->reference) }}">@csrf<x-button variant="outline-gold" size="sm" type="submit" data-loading-label="{{ trans('member_payments.receipt.emailing', [], 'en') }}" data-loading-label-ur="{{ trans('member_payments.receipt.emailing', [], 'ur') }}"><x-profile-icon name="mail" /> {{ __('member_payments.receipt.email') }}</x-button></form>
                </div>
                <p class="payments-subtle">{{ __('member_payments.receipt.email_help') }}</p>
            </section>
            @endif
            <section class="member-card" aria-labelledby="service-status-heading">
                <h2 id="service-status-heading">{{ __('member_payments.service_status') }}</h2>
                @php($day = fn ($value) => \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Karachi')->translatedFormat('d M Y'))
                @if($subscription)
                    @php($state = now()->lt($subscription->starts_at) ? 'scheduled' : (now()->lt($subscription->ends_at) ? 'active' : 'ended'))
                    <p>@include('payments.member._status', ['status' => $state === 'active' ? 'successful' : ($state === 'scheduled' ? 'under_review' : 'expired'), 'label' => __('member_membership.'.$subscription->plan_code)])</p>
                    <p>{{ __('member_payments.service_states.'.$state, ['start' => $day($subscription->starts_at), 'end' => $day($subscription->ends_at)]) }}</p>
                @elseif($order->status === 'under_review')
                    <p>{{ __('member_payments.service_states.waiting') }}</p>
                @else
                    <p>{{ __('member_payments.service_states.not_activated') }}</p>
                @endif
            </section>
        </div>
        @endif
    </div>

    @if($timeline->isNotEmpty())
    <section class="member-card" aria-labelledby="timeline-heading">
        <h2 id="timeline-heading">{{ __('member_payments.timeline') }}</h2>
        <ol class="payments-steps">
            @foreach($timeline as $event)
                @php($details = json_decode((string) $event->details, true) ?: [])
                <li class="payments-step payments-step--{{ $event->action }}">
                    <strong>{{ __('member_payments.timeline_events.'.$event->action, ['attempt' => $details['attempt'] ?? '']) }}</strong>
                    <time datetime="{{ \Illuminate\Support\Carbon::parse($event->occurred_at)->toIso8601String() }}">{{ $karachi($event->occurred_at) }}</time>
                </li>
            @endforeach
        </ol>
    </section>
    @endif

    @if($submissions->isNotEmpty())
    <section class="member-card" aria-labelledby="attempt-history">
        <h2 id="attempt-history">{{ __('member_payments.attempts') }}</h2>
        <ol class="payments-timeline">
            @foreach($submissions as $submission)
                <li>
                    <div><strong>{{ __('member_payments.attempt', ['number' => $submission->attempt]) }}</strong> @include('payments.member._status', ['status' => $submission->status])</div>
                    <p>{{ __('member_payments.methods.'.$submission->method) }} · {{ __('member_payments.transaction_id') }}: <bdi dir="ltr">{{ $submission->transaction_id }}</bdi> · <bdi>{{ $karachi($submission->submitted_at) }}</bdi></p>
                    @if($submission->rejection_reason)<p>{{ __('member_payments.reason') }}: <bdi>{{ $submission->rejection_reason }}</bdi></p>@endif
                    <a class="text-link" href="{{ route('member.payments.proof', [$order->reference, $submission->id]) }}" @if($submission->proof_type !== 'pdf') target="_blank" rel="noopener" @endif>{{ __('member_payments.view_proof') }}</a>
                </li>
            @endforeach
        </ol>
    </section>
    @endif
</div>
</x-member-shell>
@endsection

@extends('layouts.app')
@section('title', __('admin_payments.accounts_title').' — Baham')
@section('content')
<x-admin-shell :title="__('admin_payments.accounts_title')" :description="__('admin_payments.accounts_intro')">
    @if($errors->any())<x-alert type="error">{{ $errors->first() }}</x-alert>@endif
    <section class="member-card" aria-labelledby="add-account">
        <details @if($errors->any() && old('account_id') === 'new') open @endif>
            <summary class="baham-button baham-button--gold baham-button--md baham-interactive" id="add-account">{{ __('admin_payments.add_account') }}</summary>
            @include('payments.admin._account-form', ['action' => route('admin.payment-accounts.store'), 'method' => 'POST', 'account' => null, 'prefix' => 'new'])
        </details>
    </section>
    <section class="member-card" aria-labelledby="account-list">
        <h2 id="account-list">{{ __('admin_payments.accounts_title') }}</h2>
        @forelse($accounts as $account)
            <article class="payments-account @unless($account->is_active) is-inactive @endunless">
                <header><h3>{{ __('member_payments.methods.'.$account->method) }} · <bdi>{{ $account->account_title }}</bdi></h3><span class="settings-badge">{{ $account->is_active ? __('admin_payments.active') : __('admin_payments.inactive') }}</span></header>
                <p><span class="payments-code" dir="ltr">{{ $account->account_number }}</span>@if($account->iban) · <span dir="ltr">{{ $account->iban }}</span>@endif @if($account->bank_name) · <bdi>{{ $account->bank_name }}</bdi>@endif</p>
                @if($account->instructions)<p class="payments-instructions" dir="auto">{{ $account->instructions }}</p>@endif
                <div class="payments-account-actions">
                    <details @if((int) old('account_id') === $account->id) open @endif><summary class="baham-button baham-button--secondary baham-button--sm baham-interactive">{{ __('admin_payments.edit') }}</summary>
                        @include('payments.admin._account-form', ['action' => route('admin.payment-accounts.update', $account->id), 'method' => 'PUT', 'account' => $account, 'prefix' => 'a'.$account->id])
                    </details>
                    <form method="POST" action="{{ route('admin.payment-accounts.status', $account->id) }}" @if($account->is_active) data-confirm-submit="{{ __('admin_payments.deactivate') }}?" @endif>@csrf<input type="hidden" name="active" value="{{ $account->is_active ? 0 : 1 }}"><x-button :variant="$account->is_active ? 'outline-burgundy' : 'emerald'" size="sm" type="submit">{{ $account->is_active ? __('admin_payments.deactivate') : __('admin_payments.activate') }}</x-button></form>
                </div>
            </article>
        @empty
            <p class="settings-info">{{ __('admin_payments.no_accounts') }}</p>
        @endforelse
    </section>
</x-admin-shell>
@endsection

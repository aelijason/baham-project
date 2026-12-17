@extends('layouts.app')
@section('title', __('finance_overview.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('finance_overview.preview') }}</p>
    <h1>{{ __('finance_overview.title') }}</h1>
    <p>{{ __('finance_overview.notice') }}</p>
    <p><a href="{{ route('admin.home') }}">{{ __('finance_overview.back') }}</a></p>
    <p><a href="{{ route('admin-report.index') }}">{{ __('admin_report.title') }}</a></p>
    <nav aria-label="{{ __('finance_overview.tools') }}">
        <p><a href="{{ route('regional-preview.admin') }}">{{ __('regional_preview.admin_title') }}</a></p>
        <p><a href="{{ route('bank-preview.admin') }}">{{ __('bank_preview.admin_title') }}</a></p>
        <p><a href="{{ route('payments.preview.admin') }}">{{ __('payments.admin_title') }}</a></p>
        <p><a href="{{ route('commission-preview.index') }}">{{ __('commission_preview.title') }}</a></p>
        <p><a href="{{ route('withdrawal-preview.index') }}">{{ __('withdrawal_preview.title') }}</a></p>
    </nav>
    <h2>{{ __('finance_overview.regional_orders') }}</h2>
    @forelse($regionalOrders as $order)
        <div class="availability"><p>#{{ $order->id }} · {{ $order->region }} · {{ $order->amount_minor }} {{ $order->currency }} {{ __('finance_overview.minor_units') }}</p></div>
    @empty <p>{{ __('finance_overview.empty') }}</p> @endforelse
    {{ $regionalOrders->withQueryString()->links() }}
    @foreach(['orders' => $orders, 'payments' => $payments, 'refunds' => $refunds] as $kind => $records)
        <h2>{{ __('finance_overview.'.$kind) }}</h2>
        @forelse($records as $record)
            <div class="availability"><p>#{{ $record->id }} · {{ $record->amount_minor }} {{ $record->currency }} {{ __('finance_overview.minor_units') }} · {{ $record->fixture_state }}</p></div>
        @empty <p>{{ __('finance_overview.empty') }}</p> @endforelse
        {{ $records->withQueryString()->links() }}
    @endforeach
</section>
@endsection

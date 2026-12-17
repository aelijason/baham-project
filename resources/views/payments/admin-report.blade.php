@extends('layouts.app')
@section('title', __('admin_report.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('finance_overview.preview') }}</p><h1>{{ __('admin_report.title') }}</h1>
    <p>{{ __('admin_report.notice') }}</p>
    <p><a href="{{ route('finance-overview.index') }}">{{ __('finance_overview.title') }}</a></p>
    <p><a href="{{ route('admin-report.export') }}">{{ __('admin_report.download') }}</a></p>
    <h2>{{ __('admin_report.totals') }}</h2>
    @forelse($rows as $row)
        <div class="availability"><p>{{ __('finance_overview.'.$row['category']) }} · {{ $row['currency'] }} · {{ $row['count'] }} {{ __('admin_report.records') }} · {{ $row['amount'] }} {{ __('finance_overview.minor_units') }}</p></div>
    @empty <p>{{ __('finance_overview.empty') }}</p> @endforelse
    <h2>{{ __('admin_report.audit') }}</h2><p>{{ __('admin_report.audit_notice') }}</p>
    @forelse($events as $event)
        <div class="availability"><p>#{{ $event->id }} · {{ $event->section }} · {{ $event->created_at }}</p></div>
    @empty <p>{{ __('finance_overview.empty') }}</p> @endforelse
    {{ $events->links() }}
</section>
@endsection

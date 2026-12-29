@extends('layouts.app')
@section('title', __('admin_payments.reviews_title').' — Baham')
@section('content')
<x-admin-shell :title="__('admin_payments.reviews_title')" :description="__('admin_payments.reviews_intro')">
    <div class="payments-admin-bar">
        <span class="settings-badge">{{ __('admin_payments.pending_count', ['count' => number_format($pendingCount)]) }}</span>
        @if($alerts)
            <form method="POST" action="{{ route('admin.payments.alerts.read') }}" class="payments-alerts">@csrf<span role="status">{{ __('admin_payments.alerts', ['count' => $alerts]) }}</span><x-button variant="secondary" size="xs" type="submit">{{ __('admin_payments.mark_read') }}</x-button></form>
        @endif
    </div>
    <section class="member-card">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="admin-filters payments-admin-filters">
            <div><label for="q">{{ __('admin_payments.search') }}</label><input id="q" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}"></div>
            <div><label for="status">{{ __('admin_payments.status') }}</label><select id="status" name="status">@foreach(['under_review', 'approved', 'rejected', 'all'] as $value)<option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $value === 'all' ? __('admin_payments.all') : __('admin_payments.statuses.'.$value) }}</option>@endforeach</select></div>
            <div><label for="method">{{ __('admin_payments.method') }}</label><select id="method" name="method"><option value="">{{ __('admin_payments.all') }}</option>@foreach(config('payments.methods') as $value)<option value="{{ $value }}" @selected(($filters['method'] ?? '') === $value)>{{ __('member_payments.methods.'.$value) }}</option>@endforeach</select></div>
            <div><label for="from">{{ __('admin_payments.from') }}</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
            <div><label for="to">{{ __('admin_payments.to') }}</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="payments-filter-actions"><x-button variant="emerald" size="sm" type="submit">{{ __('admin_payments.filter') }}</x-button><a class="text-link" href="{{ route('admin.payments.index') }}">{{ __('admin_payments.reset') }}</a></div>
        </form>
        @if($errors->any())<x-alert type="error">{{ $errors->first() }}</x-alert>@endif
        <div class="admin-table-wrap" tabindex="0" role="region" aria-label="{{ __('admin_payments.reviews_title') }}"><table class="admin-table payments-table">
            <thead><tr><th scope="col">{{ __('admin_payments.submitted') }}</th><th scope="col">{{ __('admin_payments.reference') }}</th><th scope="col">{{ __('admin_payments.member') }}</th><th scope="col">{{ __('admin_payments.method') }}</th><th scope="col">{{ __('admin_payments.transaction_id') }}</th><th scope="col">{{ __('admin_payments.amount') }}</th><th scope="col">{{ __('admin_payments.status') }}</th><th scope="col"><span class="sr-only">{{ __('admin_payments.review') }}</span></th></tr></thead>
            <tbody>
            @forelse($submissions as $row)
                <tr>
                    <td data-label="{{ __('admin_payments.submitted') }}">{{ \Illuminate\Support\Carbon::parse($row->submitted_at)->timezone('Asia/Karachi')->translatedFormat('d M Y, h:i A') }}</td>
                    <td data-label="{{ __('admin_payments.reference') }}"><span dir="ltr">{{ $row->reference }}</span> <small>#{{ $row->attempt }}</small></td>
                    <td data-label="{{ __('admin_payments.member') }}"><span class="admin-email" dir="ltr">{{ $row->email ?? '—' }}</span></td>
                    <td data-label="{{ __('admin_payments.method') }}">{{ __('member_payments.methods.'.$row->method) }}</td>
                    <td data-label="{{ __('admin_payments.transaction_id') }}"><span dir="ltr">{{ $row->transaction_id }}</span></td>
                    <td data-label="{{ __('admin_payments.amount') }}"><span dir="ltr">PKR {{ \App\Modules\Billing\ManualPayments::formatMinor((int) $row->total_minor) }}</span></td>
                    <td data-label="{{ __('admin_payments.status') }}"><span class="payment-status payment-status--{{ $row->status }}">{{ __('admin_payments.statuses.'.$row->status) }}</span></td>
                    <td><x-button :variant="$row->status === 'under_review' ? 'emerald' : 'secondary'" size="xs" :href="route('admin.payments.show', $row->id)">{{ __('admin_payments.review') }}</x-button></td>
                </tr>
            @empty
                <tr><td colspan="8" class="admin-empty">{{ __('admin_payments.empty') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="admin-pagination">{{ $submissions->links() }}</div>
    </section>
</x-admin-shell>
@endsection

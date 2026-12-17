@extends('layouts.app')
@section('title', __('identity_admin.title').' — Baham')
@section('content')
<x-admin-shell :title="__('identity_admin.title')" :description="__('identity_admin.intro')">
    <section class="identity-admin-summary" aria-label="{{ __('identity_admin.summary') }}">
        @foreach(['pending', 'under_review', 'resubmission', 'approved', 'rejected', 'revoked'] as $key)
            <a class="identity-admin-stat identity-admin-stat-{{ $key }}" href="{{ route('identity-verification.queue', ['status' => $key]) }}"><span>{{ __('identity_admin.status_'.$key) }}</span><strong>{{ $counts[$key] ?? 0 }}</strong></a>
        @endforeach
        <a class="identity-admin-stat" href="{{ route('identity-verification.queue', ['status' => 'all']) }}"><span>{{ __('identity_admin.all_requests') }}</span><strong>{{ $counts->sum() }}</strong></a>
        @if(($counts['photos_reviewed'] ?? 0) > 0)<a class="identity-admin-stat" href="{{ route('identity-verification.queue', ['status' => 'photos_reviewed']) }}"><span>{{ __('identity_admin.status_photos_reviewed') }}</span><strong>{{ $counts['photos_reviewed'] }}</strong></a>@endif
    </section>
    <section class="member-card identity-admin-list" aria-labelledby="identity-admin-list-title">
        <div class="identity-admin-list-heading"><div><h2 id="identity-admin-list-title">{{ __('identity_admin.requests') }}</h2><p>{{ __('identity_admin.list_help') }}</p></div></div>
        <form class="identity-admin-filters" method="GET" action="{{ route('identity-verification.queue') }}">
            <label class="identity-admin-search"><span>{{ __('identity_admin.search') }}</span><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="{{ __('identity_admin.search_hint') }}"></label>
            <label><span>{{ __('identity_admin.status') }}</span><select name="status">@foreach(['pending', 'under_review', 'resubmission', 'approved', 'rejected', 'revoked', 'photos_reviewed', 'all'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ __('identity_admin.status_'.$option) }}</option>@endforeach</select></label>
            <label><span>{{ __('identity_admin.method') }}</span><select name="method">@foreach(['all', 'cnic', 'face'] as $option)<option value="{{ $option }}" @selected($method === $option)>{{ __('identity_admin.method_'.$option) }}</option>@endforeach</select></label>
            <button class="button baham-interactive" type="submit">{{ __('identity_admin.apply') }}</button>
            <a class="identity-admin-reset" href="{{ route('identity-verification.queue') }}">{{ __('identity_admin.reset') }}</a>
        </form>
        <div class="admin-table-wrap identity-admin-table-wrap" tabindex="0" role="region" aria-label="{{ __('identity_admin.requests') }}">
            <table class="admin-table identity-admin-table"><thead><tr><th scope="col">{{ __('identity_admin.request') }}</th><th scope="col">{{ __('identity_admin.member') }}</th><th scope="col">{{ __('identity_admin.method') }}</th><th scope="col">{{ __('identity_admin.submitted') }}</th><th scope="col">{{ __('identity_admin.status') }}</th><th scope="col"><span class="sr-only">{{ __('identity_admin.actions') }}</span></th></tr></thead><tbody>
            @forelse($records as $record)
                <tr><td><a class="identity-admin-request-id" href="{{ route('identity-verification.show', $record->id) }}">#{{ $record->id }}</a></td><td><strong>{{ $record->member_name }}</strong><small>{{ $record->member_email }}</small></td><td>{{ __('identity_admin.method_'.$record->method) }}</td><td>{{ \Illuminate\Support\Carbon::parse($record->submitted_at)->translatedFormat('j M Y, H:i') }}</td><td><span class="identity-admin-status identity-admin-status-{{ $record->status }}">{{ __('identity_admin.status_'.$record->status) }}</span></td><td><a class="identity-admin-open" href="{{ route('identity-verification.show', $record->id) }}">{{ __('identity_admin.open') }} <span aria-hidden="true">→</span></a></td></tr>
            @empty
                <tr><td colspan="6"><div class="identity-admin-empty"><strong>{{ __('identity_admin.empty_title') }}</strong><span>{{ __('identity_admin.empty_help') }}</span></div></td></tr>
            @endforelse
            </tbody></table>
        </div>
        <div class="admin-pagination">{{ $records->links() }}</div>
    </section>
</x-admin-shell>
@endsection

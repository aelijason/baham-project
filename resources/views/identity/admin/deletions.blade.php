@extends('layouts.app')
@section('title', __('admin.deletions').' — Baham')
@section('content')
<x-admin-shell :title="__('admin.deletions')" :description="__('admin.deletion_help')">
<section class="member-card"><div class="admin-table-wrap" tabindex="0" role="region" aria-label="{{ __('admin.deletions') }}"><table class="admin-table"><thead><tr><th scope="col">{{ __('admin.member') }}</th><th scope="col">{{ __('admin.requested') }} ({{ config('app.timezone') }})</th><th scope="col">{{ __('admin.status') }}</th></tr></thead><tbody>
@forelse($requests as $entry)<tr><td><a href="{{ route('admin.member', $entry->id) }}#deletion">{{ __('admin.member') }} #{{ $entry->id }}</a><span class="admin-email" dir="ltr">{{ $entry->email }}</span></td><td>{{ \App\Modules\Identity\Support\AdminDate::format($entry->requested_at) }}</td><td>{{ __('admin.request_recorded') }}</td></tr>@empty<tr><td colspan="3" class="admin-empty">{{ __('admin.no_requests') }}</td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $requests->links() }}</div></section>
</x-admin-shell>
@endsection

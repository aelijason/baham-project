@extends('layouts.app')
@section('title', __('admin.audit').' — Baham')
@section('content')
<x-admin-shell :title="__('admin.audit')" :description="__('admin.audit_help')">
<section class="member-card"><div class="admin-table-wrap" tabindex="0" role="region" aria-label="{{ __('admin.audit') }}"><table class="admin-table"><thead><tr><th scope="col">{{ __('admin.time') }} ({{ config('app.timezone') }})</th><th scope="col">{{ __('admin.actor') }}</th><th scope="col">{{ __('admin.action') }}</th><th scope="col">{{ __('admin.member') }}</th></tr></thead><tbody>
@foreach($events as $event)<tr><td>{{ \App\Modules\Identity\Support\AdminDate::format($event->occurred_at) }}</td><td>#{{ $event->actor_id }}</td><td>{{ __('admin.action_'.$event->action) }}</td><td>{{ $event->member_id ? '#'.$event->member_id : '—' }}</td></tr>@endforeach
</tbody></table></div><div class="admin-pagination">{{ $events->links() }}</div></section>
</x-admin-shell>
@endsection

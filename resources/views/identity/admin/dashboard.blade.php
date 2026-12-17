@extends('layouts.app')
@section('title', __('admin.overview').' — Baham')
@section('content')
<x-admin-shell :title="__('admin.dashboard')" :description="__('admin.intro')">
    <div class="admin-stats">
        @foreach(['members' => 'admin.members', 'verified' => 'admin.verified_emails', 'pending' => 'admin.pending_emails', 'complete' => 'admin.completed_profiles', 'deletions' => 'admin.deletions'] as $key => $label)
        <a class="member-card admin-stat" href="{{ $key === 'deletions' ? route('admin.deletions') : route('admin.members', match($key) { 'verified' => ['email_status' => 'verified'], 'pending' => ['email_status' => 'pending'], 'complete' => ['profile_status' => 'complete'], default => [] }) }}"><span>{{ __($label) }}</span><strong>{{ number_format($stats[$key]) }}</strong><span class="admin-stat-link">{{ __('admin.view_records') }} →</span></a>
        @endforeach
    </div>
    <section class="member-card"><div class="admin-section-heading"><h2>{{ __('admin.recent_members') }}</h2><a class="text-link" href="{{ route('admin.members') }}">{{ __('admin.view_members') }} →</a></div><x-admin-member-table :members="$recent" /></section>
    <section class="member-card member-privacy-card"><x-registration-icon name="shield-lock" /><div><h2>{{ __('admin.approval_note') }}</h2><p>{{ __('admin.approval_help') }}</p></div></section>
</x-admin-shell>
@endsection

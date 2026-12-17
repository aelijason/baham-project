@extends('layouts.app')
@section('title', __('admin.members').' — Baham')
@section('content')
<x-admin-shell :title="__('admin.members')" :description="__('admin.members_intro')">
    <section class="member-card">
        <form method="GET" action="{{ route('admin.members') }}" class="admin-filters">
            <div><label for="member-search">{{ __('admin.search') }}</label><input id="member-search" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('admin.search_hint') }}"></div>
            <div><label for="email-status">{{ __('admin.email_status') }}</label><select id="email-status" name="email_status"><option value="">{{ __('admin.all') }}</option><option value="verified" @selected(($filters['email_status'] ?? '') === 'verified')>{{ __('admin.verified') }}</option><option value="pending" @selected(($filters['email_status'] ?? '') === 'pending')>{{ __('admin.pending') }}</option></select></div>
            <div><label for="profile-status">{{ __('admin.profile_status') }}</label><select id="profile-status" name="profile_status"><option value="">{{ __('admin.all') }}</option><option value="complete" @selected(($filters['profile_status'] ?? '') === 'complete')>{{ __('profile.complete') }}</option><option value="draft" @selected(($filters['profile_status'] ?? '') === 'draft')>{{ __('member.draft') }}</option></select></div>
            <button class="button baham-interactive" type="submit">{{ __('admin.filter') }}</button><a class="text-link" href="{{ route('admin.members') }}">{{ __('admin.clear') }}</a>
        </form>
        <p class="admin-muted">{{ __('admin.results', ['count' => $members->total()]) }}</p>
        <x-admin-member-table :members="$members" />
        <div class="admin-pagination">{{ $members->links() }}</div>
    </section>
</x-admin-shell>
@endsection

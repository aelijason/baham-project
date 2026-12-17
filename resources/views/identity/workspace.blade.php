@extends('layouts.app')

@section('title', $role->label().' workspace — Baham')

@section('content')
    <section class="intro" aria-labelledby="workspace-heading">
        <p class="eyebrow">Your workspace</p>
        <h1 id="workspace-heading">{{ $role->label() }} workspace</h1>
        @if($role === \App\Modules\Identity\Enums\Role::Member)
            @if($stats !== null)
                <section class="synthetic-dashboard" aria-labelledby="test-dashboard-title">
                    <p class="eyebrow">{{ __('dashboard.notice') }}</p>
                    <h2 id="test-dashboard-title">{{ __('dashboard.title') }}</h2>
                    <p>{{ __('dashboard.explanation') }}</p>
                    <div class="synthetic-dashboard-grid">
                        <div class="synthetic-dashboard-card"><strong>{{ $stats['likes'] }}</strong><span>{{ __('dashboard.likes') }}</span></div>
                        <div class="synthetic-dashboard-card"><strong>{{ $stats['pending'] }}</strong><span>{{ __('dashboard.pending') }}</span></div>
                        <div class="synthetic-dashboard-card"><strong>{{ $stats['matches'] }}</strong><span>{{ __('dashboard.matches') }}</span></div>
                        <div class="synthetic-dashboard-card"><strong>{{ $stats['updates'] }}</strong><span>{{ __('dashboard.updates') }}</span><span>{{ __('dashboard.unread', ['count' => $stats['unread']]) }}</span><a href="{{ route('discovery.notifications') }}">{{ __('dashboard.view_updates') }}</a></div>
                    </div>
                    <p>{{ __('dashboard.profile') }}: {{ $stats['profile_complete'] ? __('dashboard.complete') : __('dashboard.draft') }} · {{ __('dashboard.verification') }}: {{ __('dashboard.verification_'.$stats['verification']) }}</p>
                </section>
            @endif
            @if(\App\Modules\Verification\SyntheticPreview::enabled())
                <div class="availability"><p>{{ __('profile.intro') }}</p><a class="button" href="{{ route('profile.edit') }}">{{ __('profile.edit') }}</a></div>
            @else
                <div class="availability"><p>{{ __('account.notice') }}</p></div>
            @endif
            @can('manage-member-settings')
                <div class="availability"><a class="button" href="{{ route('settings.edit') }}">{{ __('settings.title') }}</a></div>
            @endcan
            @can('submit-image-prototype')
                <div class="availability"><p>{{ __('image_prototype.warning') }}</p><a class="button" href="{{ route('image-prototype.form') }}">{{ __('image_prototype.title') }}</a></div>
            @endcan
            @if(\App\Modules\Verification\SyntheticPreview::enabled() && \App\Modules\Verification\SyntheticPreview::account(auth()->user()))
                <div class="availability"><p>{{ __('synthetic.notice') }}</p><a class="button" href="{{ route('synthetic.member') }}">{{ __('synthetic.title') }}</a></div>
                <div class="availability"><a class="button" href="{{ route('payments.preview.member') }}">{{ __('payments.member_title') }}</a></div>
                <div class="availability"><a class="button" href="{{ route('direct-boost.preview') }}">{{ __('boost_preview.title') }}</a></div>
                <div class="availability"><a class="button" href="{{ route('regional-preview.member') }}">{{ __('regional_preview.member_title') }}</a></div>
            @endif
            @can('view-synthetic-discovery')
                <div class="availability"><p>{{ __('discovery.notice') }}</p><a class="button" href="{{ route('discovery.preview') }}">{{ __('discovery.title') }}</a></div>
                <div class="availability"><a class="button" href="{{ route('discovery.consent.index') }}">{{ __('consent.title') }}</a></div>
            @endcan
        @elseif($role === \App\Modules\Identity\Enums\Role::Admin && \App\Modules\Verification\SyntheticPreview::enabled() && \App\Modules\Verification\SyntheticPreview::account(auth()->user()))
            <div class="availability"><a class="button" href="{{ route('finance-overview.index') }}">{{ __('finance_overview.title') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('admin-overview.show', 'accounts') }}">{{ __('admin_overview.accounts') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('admin-overview.show', 'reports') }}">{{ __('admin_overview.reports') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('discovery.admin-reports') }}">{{ __('search_profiles.report_queue') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('commission-preview.index') }}">{{ __('commission_preview.title') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('assisted-preview.index') }}">{{ __('assisted_preview.title') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('regional-preview.admin') }}">{{ __('regional_preview.admin_title') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('bank-preview.admin') }}">{{ __('bank_preview.admin_title') }}</a></div>
            <div class="availability"><a class="button" href="{{ route('payments.preview.admin') }}">{{ __('payments.admin_title') }}</a></div>
            <div class="availability"><p>{{ __('synthetic.review_notice') }}</p><a class="button" href="{{ route('synthetic.queue') }}">{{ __('synthetic.queue') }}</a></div>
            @can('review-image-prototype')
                <div class="availability"><a class="button" href="{{ route('image-prototype.queue') }}">{{ __('image_prototype.queue') }}</a></div>
            @endcan
        @else
            <div class="availability" role="status"><h2>No services are available here yet.</h2><p>Please check back as Baham becomes available.</p></div>
        @endif
    </section>
@endsection

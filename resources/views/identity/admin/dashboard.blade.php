@extends('layouts.app')
@section('title', __('admin.overview').' — Baham')
@section('content')
<x-admin-shell :title="__('admin.dashboard')" :description="__('admin.dashboard_intro')">
    <div class="admin-overview">
        <div class="admin-overview-stats" aria-label="{{ __('admin.account_summary') }}">
            @foreach([
                ['members', 'admin.members', 'sidebar-users', route('admin.members')],
                ['verified', 'admin.verified_emails', 'shield', route('admin.members', ['email_status' => 'verified'])],
                ['pending', 'admin.pending_emails', 'mail', route('admin.members', ['email_status' => 'pending'])],
                ['complete', 'admin.completed_profiles', 'person', route('admin.members', ['profile_status' => 'complete'])],
            ] as [$key, $label, $icon, $url])
                <a class="member-card admin-overview-stat" href="{{ $url }}">
                    <span class="admin-overview-icon"><x-registration-icon :name="$icon" /></span>
                    <span class="admin-overview-stat-body"><span>{{ __($label) }}</span><strong>{{ number_format($stats[$key]) }}</strong><span class="admin-overview-link">{{ __('admin.view_records') }} <x-registration-icon name="arrow" /></span></span>
                </a>
            @endforeach
        </div>

        <div class="admin-overview-panels">
            <section class="member-card admin-overview-attention" aria-labelledby="admin-attention-title">
                <div class="admin-section-heading"><h2 id="admin-attention-title"><x-registration-icon name="bell" /> {{ __('admin.requires_attention') }}</h2></div>
                @php
                    $queues = [
                        'identity' => ['admin.pending_identity', 'shield', route('identity-verification.queue', ['status' => 'pending']), 'admin.review_now'],
                        'photos' => ['admin.pending_photos', 'person', route('admin.photos.index', ['status' => 'pending']), 'admin.review_now'],
                        'reports' => ['admin.open_reports', 'sidebar-shield-check', route('discovery.admin-reports'), 'admin.view_queue'],
                        'deletions' => ['admin.recorded_deletions', 'mail', route('admin.deletions'), 'admin.view_requests'],
                    ];
                @endphp
                @if(collect($attention)->sum() === 0)<p class="admin-overview-empty">{{ __('admin.no_attention') }}</p>@endif
                <ul class="admin-overview-queues">
                    @foreach($queues as $key => [$label, $icon, $url, $action])
                        @if(array_key_exists($key, $attention))
                            <li><a href="{{ $url }}"><x-registration-icon :name="$icon" /><span>{{ __($label) }}</span><strong class="{{ $attention[$key] ? 'has-items' : '' }}">{{ number_format($attention[$key]) }}</strong><span class="admin-overview-queue-action">{{ __($action) }} <x-registration-icon name="arrow" /></span></a></li>
                        @endif
                    @endforeach
                </ul>
            </section>

            <section class="member-card admin-overview-quick" aria-labelledby="admin-quick-title">
                <div class="admin-section-heading"><h2 id="admin-quick-title"><x-registration-icon name="grid" /> {{ __('admin.quick_actions') }}</h2></div>
                <p class="admin-overview-caption">{{ __('admin.quick_actions_help') }}</p>
                <div class="admin-overview-shortcuts">
                    <x-button variant="secondary" :href="route('admin.members')"><x-registration-icon name="sidebar-users" /> {{ __('admin.manage_members') }}</x-button>
                    @if(array_key_exists('identity', $attention))<x-button variant="secondary" :href="route('identity-verification.queue')"><x-registration-icon name="shield" /> {{ __('admin.review_identity') }}</x-button>@endif
                    @if(array_key_exists('photos', $attention))<x-button variant="secondary" :href="route('admin.photos.index')"><x-registration-icon name="person" /> {{ __('admin.review_photos') }}</x-button>@endif
                    <x-button variant="secondary" :href="route('discovery.admin-reports')"><x-registration-icon name="sidebar-shield-check" /> {{ __('admin.review_reports') }}</x-button>
                </div>
            </section>
        </div>

        <div class="admin-overview-panels">
            <section class="member-card admin-overview-decisions" aria-labelledby="admin-decisions-title">
                <div class="admin-section-heading"><h2 id="admin-decisions-title"><x-registration-icon name="shield" /> {{ __('admin.recent_decisions') }}</h2></div>
                <p class="admin-overview-caption">{{ __('admin.decision_scope') }}</p>
                <ol class="admin-overview-events">
                    @forelse($decisions as $decision)
                        <li><span class="admin-overview-dot" aria-hidden="true"></span><div><strong>{{ __($decision['label']) }}</strong><small>@if($decision['actor_id']){{ __('admin.actor') }} #{{ $decision['actor_id'] }} · @endif<time datetime="{{ \Carbon\CarbonImmutable::parse($decision['time'])->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($decision['time']) }}</time></small></div></li>
                    @empty
                        <li class="admin-overview-empty">{{ __('admin.no_decisions') }}</li>
                    @endforelse
                </ol>
            </section>
            <section class="member-card admin-overview-activity" aria-labelledby="admin-activity-title">
                <div class="admin-section-heading"><h2 id="admin-activity-title"><x-registration-icon name="sidebar-eye" /> {{ __('admin.recent_activity') }}</h2><a class="text-link" href="{{ route('admin.audit') }}">{{ __('admin.view_audit') }} <span aria-hidden="true">→</span></a></div>
                <p class="admin-overview-caption">{{ __('admin.activity_scope') }}</p>
                <ol class="admin-overview-events">
                    @forelse($activity as $event)
                        <li><span class="admin-overview-dot" aria-hidden="true"></span><div><strong>{{ \Illuminate\Support\Facades\Lang::has('admin.action_'.$event->action) ? __('admin.action_'.$event->action) : __('admin.activity_other') }}</strong><small>{{ __('admin.actor') }} #{{ $event->actor_id }} · <time datetime="{{ \Carbon\CarbonImmutable::parse($event->occurred_at)->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($event->occurred_at) }}</time></small></div></li>
                    @empty
                        <li class="admin-overview-empty">{{ __('admin.no_activity') }}</li>
                    @endforelse
                </ol>
            </section>
        </div>

        <section class="member-card admin-overview-members" aria-labelledby="admin-recent-title">
            <div class="admin-section-heading"><h2 id="admin-recent-title"><x-registration-icon name="sidebar-users" /> {{ __('admin.recent_members') }}</h2><a class="text-link" href="{{ route('admin.members') }}">{{ __('admin.view_members') }} <span aria-hidden="true">→</span></a></div>
            <x-admin-member-table :members="$recent" :profile-badges="true" />
        </section>
    </div>
</x-admin-shell>
@endsection

@php
    $headerUnread = 0;
    $headerRecent = collect();
    if (auth()->user()->role === \App\Modules\Identity\Enums\Role::Member) {
        try {
            $headerQuery = \Illuminate\Support\Facades\Schema::hasTable('member_notifications') ? app(\App\Modules\Notifications\NotificationQuery::class)->for(auth()->user())->whereNull('n.archived_at') : null;
            if ($headerQuery) {
                $headerUnread = (clone $headerQuery)->whereNull('n.read_at')->count();
                $headerRecent = (clone $headerQuery)->orderByDesc('n.created_at')->limit(5)->get(['n.*'])->filter(fn ($item) => app(\App\Modules\Notifications\NotificationCatalog::class)->visible(auth()->user(), $item));
            }
        } catch (\Illuminate\Database\QueryException $exception) {
            // A nonessential header feed must not replace an available page or its own error response.
        }
    }
@endphp
<header class="dashboard-topbar">
    <a class="dashboard-brand" href="{{ route(auth()->user()->role->value.'.home') }}" aria-label="{{ __('navigation.my_dashboard') }}"><img src="{{ asset('images/brand/logo-dark.png') }}" width="170" height="60" alt="Baham Marriage Bureau"></a>
    <button class="dashboard-toggle dashboard-desktop-toggle baham-interactive" type="button" data-sidebar-collapse aria-controls="dashboard-sidebar" aria-expanded="true" aria-label="{{ __('navigation.collapse') }}" data-expand-label="{{ __('navigation.expand') }}" data-collapse-label="{{ __('navigation.collapse') }}" hidden><x-registration-icon name="menu" /></button>
    <details class="dashboard-search" data-header-disclosure>
        <summary><span>{{ __('navigation.search') }}</span><x-registration-icon name="search" /></summary>
        <div class="workspace-search-panel"><label for="workspace-search">{{ __('navigation.search') }}</label><input id="workspace-search" type="search" placeholder="{{ __('navigation.search_placeholder') }}" autocomplete="off" data-workspace-search><div data-workspace-results><x-dashboard-nav :show-utilities="false" :header-unread="$headerUnread" /></div><p data-workspace-empty hidden>{{ __('navigation.no_results') }}</p></div>
    </details>
    <div class="dashboard-top-actions">
        <a class="dashboard-website" href="{{ route('home') }}"><x-registration-icon name="sidebar-external-link" /><span>{{ __('navigation.visit_website') }}</span></a>
        @if(auth()->user()->role === \App\Modules\Identity\Enums\Role::Member)
            <details class="dashboard-notifications" data-header-disclosure data-notification-feed="{{ route('member.notifications.feed') }}" data-notification-empty="{{ __('notifications.empty') }}" data-notification-error="{{ __('notifications.refresh_failed') }}" data-notification-offline="{{ __('notifications.offline') }}">
                <summary aria-label="{{ __('navigation.notifications') }}"><x-registration-icon name="bell" /><span class="member-notification-badge" data-notification-count @if(!$headerUnread) hidden @endif>{{ $headerUnread > 99 ? '99+' : $headerUnread }}</span></summary>
                <div class="account-popover member-notification-popover">
                    <strong>{{ __('notifications.recent_updates') }}</strong>
                    <div data-notification-recent>@forelse($headerRecent as $item)<a href="{{ route('member.notifications.show', $item->id) }}"><span>{{ __('notifications.events.'.$item->event.'.title') }} @unless($item->read_at)· {{ __('notifications.unread') }}@endunless</span><small>{{ __('notifications.events.'.$item->event.'.body') }} · {{ \Illuminate\Support\Carbon::parse($item->created_at)->diffForHumans() }}</small></a>@empty<p>{{ __('notifications.empty') }}</p>@endforelse</div>
                    <p role="status" data-notification-refresh-error hidden></p>
                    <form method="POST" action="{{ route('member.notifications.bulk') }}">@csrf<input type="hidden" name="action" value="read_all"><x-button variant="ghost" size="xs" type="submit">{{ __('notifications.mark_all_read') }}</x-button></form>
                    <a href="{{ route('member.notifications') }}">{{ __('notifications.view_all') }}</a>
                    <a href="{{ route('settings.edit', ['section' => 'notifications']) }}">{{ __('notifications.preferences') }}</a>
                </div>
            </details>
        @else
            <details class="dashboard-notifications" data-header-disclosure><summary aria-label="{{ __('navigation.notifications') }}"><x-registration-icon name="bell" /></summary><div class="account-popover"><strong>{{ __('navigation.notifications') }}</strong><p>{{ __('navigation.notifications_unavailable') }}</p></div></details>
        @endif
        <x-account-menu />
        <button class="dashboard-toggle dashboard-mobile-toggle baham-interactive" type="button" data-sidebar-open aria-controls="dashboard-mobile-navigation" aria-expanded="false" aria-label="{{ __('navigation.open_menu') }}" hidden><x-registration-icon name="menu" /></button>
    </div>
</header>
<aside id="dashboard-sidebar" class="dashboard-sidebar member-sidebar">@if(auth()->user()->role !== \App\Modules\Identity\Enums\Role::Member)<p class="eyebrow">{{ __('navigation.role_'.auth()->user()->role->value) }}</p>@endif<x-dashboard-nav :header-unread="$headerUnread ?? 0" /><div class="dashboard-sidebar-locale"><x-header-locale variant="menu" /></div></aside>
<dialog id="dashboard-mobile-navigation" class="dashboard-drawer" aria-label="{{ __('navigation.navigation') }}"><div class="dashboard-drawer-heading"><strong>Baham</strong><button class="dashboard-toggle baham-interactive" type="button" data-sidebar-close aria-label="{{ __('navigation.close_menu') }}"><span aria-hidden="true">×</span></button></div><x-dashboard-nav :header-unread="$headerUnread ?? 0" /><x-header-locale variant="menu" /></dialog>

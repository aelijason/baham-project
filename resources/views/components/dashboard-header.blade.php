<header class="dashboard-topbar">
    <a class="dashboard-brand" href="{{ route(auth()->user()->role->value.'.home') }}" aria-label="{{ __('navigation.my_dashboard') }}"><img src="{{ asset('images/brand/logo-dark.png') }}" width="170" height="60" alt="Baham Marriage Bureau"></a>
    <button class="dashboard-toggle dashboard-desktop-toggle baham-interactive" type="button" data-sidebar-collapse aria-controls="dashboard-sidebar" aria-expanded="true" aria-label="{{ __('navigation.collapse') }}" data-expand-label="{{ __('navigation.expand') }}" data-collapse-label="{{ __('navigation.collapse') }}" hidden><x-registration-icon name="menu" /></button>
    <span class="sr-only" role="status" data-sidebar-save-status></span>
    @if(auth()->user()->role !== \App\Modules\Identity\Enums\Role::Admin || auth()->user()->can('access-admin-workspace'))
    @if(auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin)
    <div class="admin-global-search" data-admin-global-search data-url="{{ route('admin.global-search') }}" data-results-url="{{ route('admin.global-search.results') }}">
        <form method="POST" action="{{ route('admin.global-search.results') }}" class="admin-global-search-form">@csrf<input type="hidden" name="category" value="members"><label for="admin-global-input" class="sr-only">Search anything in Baham</label><x-registration-icon name="search" /><input id="admin-global-input" name="q" type="search" maxlength="100" placeholder="Search anything in Baham..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="admin-global-options" data-global-input><kbd class="admin-global-shortcut" data-global-shortcut aria-label="Control K">Ctrl K</kbd><button type="button" class="admin-global-clear" data-global-clear aria-label="Clear search" hidden>×</button></form>
        <div class="admin-global-dropdown" data-global-dropdown hidden><p role="status" aria-live="polite" data-global-status></p><div id="admin-global-options" role="listbox" data-global-groups></div><div data-global-more></div><button type="button" data-global-retry class="baham-button baham-button--secondary baham-button--sm" hidden>Try again</button></div>
    </div>
    @else
    <details class="dashboard-search" data-header-disclosure>
        <summary><span>{{ __('navigation.search') }}</span><x-registration-icon name="search" /></summary>
        <div class="workspace-search-panel">
                <label for="workspace-search">{{ __('navigation.search') }}</label><input id="workspace-search" type="search" placeholder="{{ __('navigation.search_placeholder') }}" autocomplete="off" data-workspace-search>
                <div data-workspace-results><x-dashboard-nav :show-utilities="false" /></div><p data-workspace-empty hidden>{{ __('navigation.no_results') }}</p>
        </div>
    </details>
    @endif
    @endif
    <div class="dashboard-top-actions">
        <a class="dashboard-website" href="{{ route('home') }}"><x-registration-icon name="sidebar-external-link" /><span>{{ __('navigation.visit_website') }}</span></a>
        @php
            $adminBellAllowed = false;
            $adminNotices = collect();
            $adminUnreadCount = 0;
            if (auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin && auth()->user()->can('access-admin-workspace')) {
                $mfaRequired = app()->environment('production') || config('identity.admin_mfa_required', false);
                $adminBellAllowed = !$mfaRequired || \App\Modules\Identity\Models\AdminMfa::query()->where('user_id', auth()->id())->whereNotNull('confirmed_at')->exists();
                if ($adminBellAllowed) {
                    $unread = auth()->user()->unreadNotifications()->where('type', \App\Modules\Identity\Notifications\AdminSecurityNotice::class);
                    $adminUnreadCount = (clone $unread)->count();
                    $adminNotices = $unread->latest()->limit(3)->get();
                }
            }
        @endphp
        <details class="dashboard-notifications" data-header-disclosure><summary aria-label="{{ __('navigation.notifications') }}@if($adminUnreadCount), {{ $adminUnreadCount }} unread @endif"><x-registration-icon name="bell" />@if($adminUnreadCount)<span class="admin-bell-count" aria-hidden="true">{{ $adminUnreadCount > 99 ? '99+' : $adminUnreadCount }}</span>@endif</summary><div class="account-popover"><strong>{{ __('navigation.notifications') }}</strong>@if(auth()->user()->role === \App\Modules\Identity\Enums\Role::Member)<a href="{{ route('discovery.interaction-notifications') }}">{{ __('dashboard.view_updates') }}</a>@elseif(auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin && auth()->user()->can('access-admin-workspace'))
            @if($adminBellAllowed)
                @forelse($adminNotices as $notice)<p><strong>{{ $notice->data['title'] ?? 'Security notification' }}</strong></p>@empty<p>No unread notifications.</p>@endforelse
                <a href="{{ route('admin.notifications') }}">View notifications</a>
            @else<p>Complete two-factor setup to view notifications.</p>@endif
        @elseif(auth()->user()->can('view-synthetic-discovery'))<a href="{{ route('discovery.notifications') }}">{{ __('dashboard.view_updates') }}</a>@else<p>{{ __('navigation.notifications_unavailable') }}</p>@endif</div></details>
        <x-account-menu />
        <button class="dashboard-toggle dashboard-mobile-toggle baham-interactive" type="button" data-sidebar-open aria-controls="dashboard-mobile-navigation" aria-expanded="false" aria-label="{{ __('navigation.open_menu') }}" hidden><x-registration-icon name="menu" /></button>
    </div>
</header>
<aside id="dashboard-sidebar" class="dashboard-sidebar member-sidebar">@if(auth()->user()->role !== \App\Modules\Identity\Enums\Role::Member)<p class="eyebrow">{{ __('navigation.role_'.auth()->user()->role->value) }}</p>@endif<x-dashboard-nav />@if(auth()->user()->role !== \App\Modules\Identity\Enums\Role::Admin)<div class="dashboard-sidebar-locale"><x-header-locale variant="menu" /></div>@endif</aside>
<dialog id="dashboard-mobile-navigation" class="dashboard-drawer" aria-label="{{ __('navigation.navigation') }}"><div class="dashboard-drawer-heading"><strong>Baham</strong><button class="dashboard-toggle baham-interactive" type="button" data-sidebar-close aria-label="{{ __('navigation.close_menu') }}"><span aria-hidden="true">×</span></button></div><x-dashboard-nav />@if(auth()->user()->role !== \App\Modules\Identity\Enums\Role::Admin)<x-header-locale variant="menu" />@endif</dialog>

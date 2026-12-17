<header class="dashboard-topbar">
    <a class="dashboard-brand" href="{{ route(auth()->user()->role->value.'.home') }}" aria-label="{{ __('navigation.my_dashboard') }}"><img src="{{ asset('images/brand/logo-dark.png') }}" width="170" height="60" alt="Baham Marriage Bureau"></a>
    <button class="dashboard-toggle dashboard-desktop-toggle baham-interactive" type="button" data-sidebar-collapse aria-controls="dashboard-sidebar" aria-expanded="true" aria-label="{{ __('navigation.collapse') }}" data-expand-label="{{ __('navigation.expand') }}" data-collapse-label="{{ __('navigation.collapse') }}" hidden><x-registration-icon name="menu" /></button>
    <details class="dashboard-search" data-header-disclosure>
        <summary><span>{{ __('navigation.search') }}</span><x-registration-icon name="search" /></summary>
        <div class="workspace-search-panel"><label for="workspace-search">{{ __('navigation.search') }}</label><input id="workspace-search" type="search" placeholder="{{ __('navigation.search_placeholder') }}" autocomplete="off" data-workspace-search><div data-workspace-results><x-dashboard-nav :show-utilities="false" /></div><p data-workspace-empty hidden>{{ __('navigation.no_results') }}</p></div>
    </details>
    <div class="dashboard-top-actions">
        <a class="dashboard-website" href="{{ route('home') }}"><x-registration-icon name="sidebar-external-link" /><span>{{ __('navigation.visit_website') }}</span></a>
        <details class="dashboard-notifications" data-header-disclosure><summary aria-label="{{ __('navigation.notifications') }}"><x-registration-icon name="bell" /></summary><div class="account-popover"><strong>{{ __('navigation.notifications') }}</strong>@if(auth()->user()->role === \App\Modules\Identity\Enums\Role::Member)<a href="{{ route('discovery.interaction-notifications') }}">{{ __('dashboard.view_updates') }}</a>@elseif(auth()->user()->can('view-synthetic-discovery'))<a href="{{ route('discovery.notifications') }}">{{ __('dashboard.view_updates') }}</a>@else<p>{{ __('navigation.notifications_unavailable') }}</p>@endif</div></details>
        <x-account-menu />
        <button class="dashboard-toggle dashboard-mobile-toggle baham-interactive" type="button" data-sidebar-open aria-controls="dashboard-mobile-navigation" aria-expanded="false" aria-label="{{ __('navigation.open_menu') }}" hidden><x-registration-icon name="menu" /></button>
    </div>
</header>
<aside id="dashboard-sidebar" class="dashboard-sidebar member-sidebar">@if(auth()->user()->role !== \App\Modules\Identity\Enums\Role::Member)<p class="eyebrow">{{ __('navigation.role_'.auth()->user()->role->value) }}</p>@endif<x-dashboard-nav /><div class="dashboard-sidebar-locale"><x-header-locale variant="menu" /></div></aside>
<dialog id="dashboard-mobile-navigation" class="dashboard-drawer" aria-label="{{ __('navigation.navigation') }}"><div class="dashboard-drawer-heading"><strong>Baham</strong><button class="dashboard-toggle baham-interactive" type="button" data-sidebar-close aria-label="{{ __('navigation.close_menu') }}"><span aria-hidden="true">×</span></button></div><x-dashboard-nav /><x-header-locale variant="menu" /></dialog>

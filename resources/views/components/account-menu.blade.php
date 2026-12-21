@php($showAdminPhoto = request()->is('admin', 'admin/*') && auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin && auth()->user()->can('access-admin-workspace') && auth()->user()->adminPhoto)
<details class="account-menu" data-header-disclosure>
    <summary aria-label="{{ __('navigation.account') }}"><span class="account-avatar" aria-hidden="true">@if($showAdminPhoto)<img src="{{ route('admin.photo.show') }}" alt="">@else{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}@endif</span><span class="account-caption"><strong>{{ auth()->user()->name }}</strong><small>{{ __('navigation.role_'.auth()->user()->role->value) }}</small></span><svg class="account-chevron" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 7.5 5 5 5-5"/></svg></summary>
    <div class="account-popover account-menu-popover">
        <div class="account-menu-identity">
            @if($showAdminPhoto)<span class="account-avatar" aria-hidden="true"><img src="{{ route('admin.photo.show') }}" alt=""></span>@endif
            @if(auth()->user()->hasVerifiedEmail())
                <span class="account-verified"><x-registration-icon name="sidebar-shield-check" />{{ __('member.email_verified') }}</span>
            @elseif(auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin)
                <span class="admin-notification-unread">Email not verified</span>
            @endif
            <p class="account-email" dir="ltr">{{ auth()->user()->email }}</p>
        </div>
        <nav class="account-menu-links" aria-label="{{ __('navigation.account') }}">
            <a class="account-menu-dashboard" href="{{ route(auth()->user()->hasVerifiedEmail() ? auth()->user()->role->value.'.home' : 'verification.notice') }}" @if(request()->routeIs('member.home', 'agent.home', 'admin.home')) aria-current="page" @endif><x-registration-icon name="sidebar-layout-dashboard" /><span>{{ __('navigation.my_dashboard') }}</span></a>
            @can('manage-member-settings')<a href="{{ route('settings.edit') }}"><x-registration-icon name="sidebar-settings" /><span>{{ __('settings.title') }}</span></a>@endcan
            @if(auth()->user()->role === \App\Modules\Identity\Enums\Role::Admin && auth()->user()->can('access-admin-workspace'))
                <a href="{{ route('admin.settings') }}#admin-personal-title"><x-registration-icon name="sidebar-user-round" /><span>My profile</span></a>
                <a href="{{ route('admin.settings') }}"><x-registration-icon name="sidebar-settings" /><span>Account settings</span></a>
                <a href="{{ route('admin.settings.security') }}"><x-registration-icon name="sidebar-shield-check" /><span>Security settings</span></a>
                <a href="{{ route('admin.settings.notifications') }}"><x-registration-icon name="sidebar-bell" /><span>Notification preferences</span></a>
            @endif
            <a href="{{ route('home') }}"><x-registration-icon name="sidebar-external-link" /><span>{{ __('navigation.visit_website') }}</span></a>
        </nav>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="baham-button baham-button--ghost baham-button--sm baham-interactive account-menu-logout" type="submit"><x-registration-icon name="sidebar-log-out" /><span>{{ __('identity.logout') }}</span></button></form>
    </div>
</details>

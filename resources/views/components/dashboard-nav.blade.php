@props(['showUtilities' => true, 'headerUnread' => 0])
@php $role = auth()->user()->role; @endphp
<nav class="dashboard-links" aria-label="{{ __('navigation.role_'.$role->value).' '.__('navigation.navigation') }}" data-dashboard-links>
    @if($role === \App\Modules\Identity\Enums\Role::Member)
        @php
            $groups = [
                'workspace' => [
                    ['overview', 'member.home', 'sidebar-layout-dashboard', request()->routeIs('member.home')],
                    ['my_profile', 'profile.edit', 'sidebar-user-round', request()->routeIs('profile.edit')],
                    ['preferences', 'member.preferences', 'sidebar-sliders-horizontal', request()->routeIs('member.preferences')],
                    ['verification', 'member.identity-verification', 'sidebar-shield-check', request()->routeIs('member.identity-verification')],
                ],
                'find_match' => [
                    ['search_profiles', 'discovery.search', 'sidebar-search', request()->routeIs('member.upcoming.search_profiles', 'discovery.search', 'discovery.search.profile', 'discovery.photos', 'discovery.saved-searches')],
                    ['recommended_matches', 'member.upcoming.recommended_matches', 'sidebar-heart-handshake', request()->routeIs('member.upcoming.recommended_matches')],
                    ['interest_requests', 'discovery.interests', 'sidebar-heart', request()->routeIs('member.upcoming.interest_requests', 'discovery.interests', 'discovery.photo-requests')],
                    ['saved_profiles', 'member.upcoming.saved_profiles', 'sidebar-bookmark', request()->routeIs('member.upcoming.saved_profiles')],
                    ['profile_visitors', 'member.upcoming.profile_visitors', 'sidebar-eye', request()->routeIs('member.upcoming.profile_visitors')],
                    ['who_likes_me', 'member.upcoming.who_likes_me', 'sidebar-heart', request()->routeIs('member.upcoming.who_likes_me')],
                    ['unlocked_contacts', 'member.upcoming.unlocked_contacts', 'sidebar-lock-open', request()->routeIs('member.upcoming.unlocked_contacts')],
                ],
                'services' => [
                    ['my_membership', 'member.membership', 'sidebar-crown', request()->routeIs('member.membership')],
                    ['personal_matchmaking', 'member.upcoming.personal_matchmaking', 'sidebar-users', request()->routeIs('member.upcoming.personal_matchmaking')],
                    ['payments_transactions', \App\Modules\Billing\ManualPayments::memberMayPay(auth()->user()) ? 'member.payments' : 'member.membership', 'sidebar-wallet', request()->routeIs('member.payments*')],
                ],
                'account' => [
                    ['notifications', 'member.notifications', 'sidebar-bell', request()->routeIs('member.notifications*')],
                    ['settings', 'settings.edit', 'sidebar-settings', request()->routeIs('settings.edit', 'member.security*')],
                    ['support', 'contact', 'sidebar-headset', request()->routeIs('contact')],
                ],
            ];
        @endphp
        @foreach($groups as $group => $items)
            <p class="member-nav-heading">{{ __('member_navigation.'.$group) }}</p>
            @foreach($items as [$key, $routeName, $icon, $active])
                <a data-member-nav-item="{{ $key }}" href="{{ route($routeName) }}" aria-label="{{ __('member_navigation.'.$key) }}" @if($active) aria-current="page" @endif><x-registration-icon :name="$icon" /><span>{{ __('member_navigation.'.$key) }}</span>@if($key === 'notifications')<span class="member-notification-badge" data-notification-count @if(!$headerUnread) hidden @endif>{{ $headerUnread > 99 ? '99+' : $headerUnread }}</span>@endif</a>
            @endforeach
        @endforeach
        @if($showUtilities)
            <a class="dashboard-visit" href="{{ route('home') }}" aria-label="{{ __('navigation.visit_website') }}"><x-registration-icon name="sidebar-globe" /><span>{{ __('navigation.visit_website') }}</span></a>
            <form class="member-nav-logout" method="POST" action="{{ route('logout') }}">@csrf<button class="baham-button baham-button--ghost baham-button--sm baham-interactive" type="submit" aria-label="{{ __('member_navigation.logout') }}"><x-registration-icon name="sidebar-log-out" /><span>{{ __('member_navigation.logout') }}</span></button></form>
        @endif
    @elseif($role === \App\Modules\Identity\Enums\Role::Admin)
        <a href="{{ route($role->value.'.home') }}" aria-label="{{ __('navigation.overview') }}" @if(request()->routeIs($role->value.'.home')) aria-current="page" @endif><x-registration-icon name="shield" /><span>{{ __('navigation.overview') }}</span></a>
        @can('access-admin-workspace')
        <a href="{{ route('discovery.admin-reports') }}"><x-registration-icon name="shield" /><span>{{ __('search_profiles.report_queue') }}</span></a>
        @can('review-manual-payments')
        @php($pendingPayments = \Illuminate\Support\Facades\DB::table('payment_submissions')->where('status', 'under_review')->count())
        <a href="{{ route('admin.payments.index') }}" aria-label="{{ __('admin_payments.nav_reviews') }}" @if(request()->routeIs('admin.payments.*')) aria-current="page" @endif><x-registration-icon name="sidebar-wallet" /><span>{{ __('admin_payments.nav_reviews') }}</span>@if($pendingPayments)<span class="member-notification-badge">{{ $pendingPayments > 99 ? '99+' : $pendingPayments }}</span>@endif</a>
        <a href="{{ route('admin.payment-accounts.index') }}" aria-label="{{ __('admin_payments.nav_accounts') }}" @if(request()->routeIs('admin.payment-accounts.*')) aria-current="page" @endif><x-registration-icon name="lock" /><span>{{ __('admin_payments.nav_accounts') }}</span></a>
        @endcan
        <a href="{{ route('identity-verification.queue') }}" aria-label="Identity review" @if(request()->routeIs('identity-verification.*')) aria-current="page" @endif><x-registration-icon name="shield" /><span>Identity review</span></a>
        @if(app()->environment(['local', 'testing']))<a href="{{ route('admin.photos.index') }}" @if(request()->routeIs('admin.photos.*')) aria-current="page" @endif><x-registration-icon name="person" /><span>Photo review</span></a>@endif
        @foreach(['admin.members' => ['family', 'admin.members'], 'admin.deletions' => ['mail', 'admin.deletions'], 'admin.audit' => ['lock', 'admin.audit']] as $routeName => [$icon, $label])
            <a href="{{ route($routeName) }}" aria-label="{{ __($label) }}" @if(request()->routeIs($routeName) || ($routeName === 'admin.members' && request()->routeIs('admin.member'))) aria-current="page" @endif><x-registration-icon :name="$icon" /><span>{{ __($label) }}</span></a>
        @endforeach
        @endcan
    @elseif($role === \App\Modules\Identity\Enums\Role::Agent)
        <a href="{{ route($role->value.'.home') }}" aria-label="{{ __('navigation.overview') }}" @if(request()->routeIs($role->value.'.home')) aria-current="page" @endif><x-registration-icon name="shield" /><span>{{ __('navigation.overview') }}</span></a>
        <a href="{{ route('agent.home') }}#agent-account" aria-label="{{ __('navigation.account') }}"><x-registration-icon name="person" /><span>{{ __('navigation.account') }}</span></a>
        <a href="{{ route('agent.home') }}#agent-services" aria-label="{{ __('navigation.agent_services') }}"><x-registration-icon name="family" /><span>{{ __('navigation.agent_services') }}</span></a>
    @endif
    @if($role !== \App\Modules\Identity\Enums\Role::Member)
        <a class="dashboard-visit" href="{{ route('home') }}" aria-label="{{ __('navigation.visit_website') }}"><x-registration-icon name="arrow" /><span>{{ __('navigation.visit_website') }}</span></a>
    @endif
</nav>

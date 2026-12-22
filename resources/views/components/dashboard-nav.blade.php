@props(['showUtilities' => true])
@php $role = auth()->user()->role; @endphp
<nav class="dashboard-links" aria-label="{{ __('navigation.role_'.$role->value).' '.__('navigation.navigation') }}" data-dashboard-links>
    @if($role === \App\Modules\Identity\Enums\Role::Member)
        @php
            $recommendationsActive = request()->routeIs('member.recommended-matches')
                || (request()->routeIs('discovery.search.profile') && request()->query('from') === 'recommendations');
            $interestsActive = request()->routeIs('discovery.interests', 'discovery.photo-requests')
                || (request()->routeIs('discovery.search.profile') && request()->query('from') === 'interests');
            $savedProfilesActive = request()->routeIs('discovery.saved-profiles')
                || (request()->routeIs('discovery.search.profile') && request()->query('from') === 'saved-profiles');
            $groups = [
                'workspace' => [
                    ['overview', 'member.home', 'sidebar-layout-dashboard', request()->routeIs('member.home')],
                    ['my_profile', 'profile.edit', 'sidebar-user-round', request()->routeIs('profile.edit')],
                    ['preferences', 'member.preferences', 'sidebar-sliders-horizontal', request()->routeIs('member.preferences')],
                    ['verification', 'member.identity-verification', 'sidebar-shield-check', request()->routeIs('member.identity-verification')],
                ],
                'find_match' => [
                    ['search_profiles', 'discovery.search', 'sidebar-search', ! $recommendationsActive && ! $interestsActive && ! $savedProfilesActive && request()->routeIs('member.upcoming.search_profiles', 'discovery.search', 'discovery.search.profile', 'discovery.photos', 'discovery.saved-searches')],
                    ['recommended_matches', 'member.recommended-matches', 'sidebar-heart-handshake', $recommendationsActive],
                    ['interest_requests', 'discovery.interests', 'sidebar-heart', $interestsActive],
                    ['saved_profiles', 'discovery.saved-profiles', 'sidebar-bookmark', $savedProfilesActive],
                    ['profile_visitors', 'discovery.profile-visitors', 'sidebar-eye', request()->routeIs('discovery.profile-visitors')],
                    ['who_likes_me', 'member.upcoming.who_likes_me', 'sidebar-heart', request()->routeIs('member.upcoming.who_likes_me')],
                    ['unlocked_contacts', 'discovery.unlocked-contacts', 'sidebar-lock-open', request()->routeIs('discovery.unlocked-contacts')],
                ],
                'services' => [
                    ['my_membership', 'member.upcoming.my_membership', 'sidebar-crown', request()->routeIs('member.upcoming.my_membership')],
                    ['personal_matchmaking', 'member.upcoming.personal_matchmaking', 'sidebar-users', request()->routeIs('member.upcoming.personal_matchmaking')],
                    ['payments_transactions', 'member.upcoming.payments_transactions', 'sidebar-wallet', request()->routeIs('member.upcoming.payments_transactions')],
                ],
                'account' => [
                    ['notifications', 'discovery.interaction-notifications', 'sidebar-bell', request()->routeIs('member.upcoming.notifications', 'discovery.interaction-notifications')],
                    ['settings', 'settings.edit', 'sidebar-settings', request()->routeIs('settings.edit', 'member.security*')],
                    ['support', 'contact', 'sidebar-headset', request()->routeIs('contact')],
                ],
            ];
        @endphp
        @foreach($groups as $group => $items)
            <p class="member-nav-heading">{{ __('member_navigation.'.$group) }}</p>
            @foreach($items as [$key, $routeName, $icon, $active])
                <a data-member-nav-item="{{ $key }}" href="{{ route($routeName) }}" aria-label="{{ __('member_navigation.'.$key) }}" @if($active) aria-current="page" @endif><x-registration-icon :name="$icon" /><span>{{ __('member_navigation.'.$key) }}</span></a>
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

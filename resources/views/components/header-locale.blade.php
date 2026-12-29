@props(['variant' => 'menu'])
@php($upcomingReturnRoutes = array_map(fn ($key) => 'member.upcoming.'.$key, array_keys(config('member_navigation'))))
<form class="language-form {{ $variant === 'quick' ? 'quick-language' : 'menu-language' }}" method="POST" action="{{ route('locale.update') }}">
    @csrf
        <input type="hidden" name="return_route" value="{{ in_array(request()->route()?->getName(), [...$upcomingReturnRoutes, 'home', 'how-it-works', 'membership', 'personal-matchmaking', 'about', 'faq', 'contact', 'safety', 'privacy', 'terms', 'agent.apply', 'login', 'register', 'password.request', 'password.reset', 'verification.notice', 'member.home', 'member.membership', 'member.notifications', 'member.preferences', 'agent.home', 'admin.home', 'admin.members', 'admin.member', 'admin.deletions', 'admin.audit', 'profile.edit', 'synthetic.member', 'synthetic.queue', 'settings.edit', 'member.identity-verification', 'image-prototype.form', 'image-prototype.queue', 'discovery.preview', 'discovery.search', 'discovery.saved-searches', 'discovery.interests', 'discovery.photo-requests', 'discovery.interaction-notifications', 'discovery.admin-reports', 'discovery.blocked', 'discovery.notifications', 'member.payments', 'member.payments.checkout', 'admin.payments.index', 'admin.payment-accounts.index'], true) ? request()->route()->getName() : (request()->routeIs('discovery.search.profile', 'discovery.photos') ? 'discovery.search' : (request()->routeIs('discovery.example') ? 'discovery.preview' : (request()->routeIs('member.payments.order') ? 'member.payments' : (request()->routeIs('admin.payments.show') ? 'admin.payments.index' : 'home')))) }}">
    @if(request()->routeIs('password.reset'))
        <input type="hidden" name="reset_token" value="{{ request()->route('token') }}">
        <input type="hidden" name="reset_email" value="{{ is_string(request()->query('email')) ? request()->query('email') : '' }}">
    @endif
    @if(request()->routeIs('admin.member'))
        <input type="hidden" name="admin_member" value="{{ request()->route('member') }}">
    @endif
    @if($variant === 'quick')
        <button class="quick-language-button baham-interactive" type="submit" name="locale" value="{{ app()->getLocale() === 'ur' ? 'en' : 'ur' }}" aria-label="{{ __('identity.switch_language') }}"><span lang="{{ app()->getLocale() === 'ur' ? 'en' : 'ur' }}">{{ app()->getLocale() === 'ur' ? 'English' : 'اردو' }}</span></button>
    @else
        <div class="language-segment" role="group" aria-label="{{ __('support.language') }}">
            <button class="language-choice baham-interactive" type="submit" name="locale" value="en" lang="en" aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">◎ English</button>
            <button class="language-choice baham-interactive" type="submit" name="locale" value="ur" lang="ur" aria-pressed="{{ app()->getLocale() === 'ur' ? 'true' : 'false' }}">اردو</button>
        </div>
        <button class="language-switch baham-interactive" type="submit" name="locale" value="{{ app()->getLocale() === 'ur' ? 'en' : 'ur' }}" aria-label="{{ __('identity.switch_language') }}"><span lang="{{ app()->getLocale() === 'ur' ? 'en' : 'ur' }}">{{ app()->getLocale() === 'ur' ? 'English' : 'اردو' }}</span></button>
    @endif
</form>

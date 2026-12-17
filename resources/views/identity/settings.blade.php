@extends('layouts.app')
@section('title', __('settings.title').' — Baham')
@section('content')
@php
    $tabs = [
        'account' => ['settings.account_information', 'user-round'],
        'privacy' => ['settings.privacy', 'eye'],
        'security' => ['settings.security', 'shield-check'],
        'notifications' => ['settings.notifications', 'bell'],
        'blocked' => ['settings.blocked_members', 'ban'],
        'management' => ['settings.account_management', 'settings'],
    ];
    $accountDeletionEnabled = app()->environment(['local', 'testing']) || (app()->environment('staging') && config('identity.staging_verification_enabled'));
    $descriptions = ['account' => 'settings.account_description', 'privacy' => 'settings.privacy_description', 'security' => 'settings.security_description', 'notifications' => 'settings.notifications_description', 'blocked' => 'settings.blocked_description', 'management' => 'settings.management_description'];
@endphp
<x-member-shell :title="__($tabs[$settingsSection][0])" :show-heading="false">
    @error('interaction')<div class="notice" role="alert">{{ $message }}</div>@enderror
    <header class="settings-screen-heading"><span class="settings-heading-icon"><x-profile-icon :name="$tabs[$settingsSection][1]" /></span><div><p class="eyebrow">{{ __('member.baham_account') }}</p><h1>{{ __($tabs[$settingsSection][0]) }}</h1><p>{{ __($descriptions[$settingsSection]) }}</p></div></header>
    <nav class="settings-tabbar" aria-label="{{ __('settings.title') }}">
        @foreach($tabs as $key => [$label, $icon])
            <a href="{{ route('settings.edit', ['section' => $key]) }}" @if($settingsSection === $key) aria-current="page" @endif><x-profile-icon :name="$icon" /><span>{{ __($label) }}</span></a>
        @endforeach
    </nav>
    <div class="settings-screen" data-settings-section="{{ $settingsSection }}">
    @if($settingsSection === 'account')
        <div class="settings-account-layout">
            <div class="settings-card-stack">
                <section class="settings-info-card"><x-profile-icon name="user-round" /><div><h2>{{ __('settings.account_name') }}</h2><p>{{ __('settings.profile_help') }}</p></div><strong>{{ auth()->user()->name }}</strong><a class="settings-action" href="{{ route('profile.edit') }}#profile-section-basic">{{ __('settings.edit_profile') }}</a></section>
                <section class="settings-info-card"><x-profile-icon name="mail" /><div><h2>{{ __('identity.email') }}</h2><p>{{ __('settings.email_change_unavailable') }}</p></div><div><strong dir="ltr">{{ auth()->user()->email }}</strong><p class="settings-badge">{{ auth()->user()->hasVerifiedEmail() ? __('member.email_verified') : __('settings.email_unverified') }}</p></div></section>
                <section class="settings-info-card"><x-profile-icon name="phone" /><div><h2>{{ __('settings.mobile_number') }}</h2><p>{{ __('settings.phone_status') }}: {{ __('settings.phone_unavailable') }}</p></div><strong dir="ltr">{{ auth()->user()->contact_phone ?: __('member.not_added') }}</strong><a class="settings-action" href="{{ route('profile.edit') }}#profile-section-contact">{{ __('settings.edit_profile') }}</a></section>
                <section class="settings-info-card"><x-profile-icon name="languages" /><div><h2>{{ __('settings.language') }}</h2><p>{{ __('settings.language_help') }}</p></div><form method="POST" action="{{ route('locale.update') }}">@csrf<input type="hidden" name="return_route" value="settings.edit"><label class="sr-only" for="account-locale">{{ __('settings.language') }}</label><select id="account-locale" name="locale"><option value="en" @selected(app()->getLocale() === 'en')>English</option><option value="ur" @selected(app()->getLocale() === 'ur')>اردو</option></select><button class="settings-action baham-interactive" type="submit">{{ __('member.save_language') }}</button></form></section>
                <section class="settings-info-card"><x-profile-icon name="clock" /><div><h2>{{ __('settings.timezone') }}</h2></div><form method="POST" action="{{ route('profile.section.update', 'security') }}" class="profile-section-form">@csrf @method('PUT') @foreach(\App\Modules\Profiles\ProfileFields::fields('security') as $name => $field)<x-profile-editor-field :field="$field" :name="$name" section="security" :value="old('_profile_section') === 'security' ? old($name) : ($editorValues['security'][$name] ?? null)" />@endforeach<button type="submit" class="settings-action baham-interactive">{{ __('settings.save_changes') }}</button></form></section>
            </div>
            <aside class="settings-member-card"><div class="settings-avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</div><h2>{{ auth()->user()->name }}</h2><span class="settings-badge">{{ __('settings.member_role') }}</span><div class="settings-member-card-body"><h3>{{ __('settings.edit_profile') }}</h3><p>{{ __('settings.profile_help') }}</p><a class="button" href="{{ route('profile.edit') }}">{{ __('settings.edit_profile') }}</a></div></aside>
        </div>
    @elseif($settingsSection === 'privacy')
        <p class="settings-note">{{ __('settings.privacy_help') }} {{ __('settings.pause_help') }}</p>
        <form method="POST" action="{{ route('profile.section.update', 'privacy') }}">@csrf @method('PUT')
            <div class="settings-two-column">
                @foreach(['visibility' => ['visibility', 'pause'], 'photo_visibility' => ['photo_visibility'], 'personal' => ['display_name_visibility', 'income_visible', 'online_visible', 'last_active_visible', 'anonymous', 'allow_matchmaking'], 'sharing' => ['disclose_family', 'disclose_lifestyle', 'disclose_partner', 'disclose_ethnicity', 'disclose_religion'], 'interest' => ['interests_from']] as $group => $names)
                    <section class="settings-panel"><div class="settings-panel-heading"><span class="settings-card-icon"><x-profile-icon :name="['visibility' => 'users-round', 'photo_visibility' => 'images', 'personal' => 'settings', 'sharing' => 'shield-check', 'interest' => 'heart'][$group]" /></span><div><h2>{{ __(['visibility' => 'Profile visibility', 'photo_visibility' => 'Photo visibility', 'personal' => 'Personal information visibility', 'sharing' => 'settings.sharing_title', 'interest' => 'Who can send interests'][$group]) }}</h2><p>{{ __('settings.privacy_group_'.$group) }}</p></div></div>
                        @if($group === 'sharing')<p>{{ __('search_profiles.disclosure_help') }}</p>@endif
                        @foreach($names as $name) @php($field = \App\Modules\Profiles\ProfileFields::fields('privacy')[$name])<x-profile-editor-field :field="$field" :name="$name" section="privacy" :value="old('_profile_section') === 'privacy' ? old($name) : ($editorValues['privacy'][$name] ?? null)" /> @endforeach
                    </section>
                @endforeach
            </div>
            <div class="settings-actions"><button type="submit" class="button baham-interactive">{{ __('settings.save_changes') }}</button></div>
        </form>
        <section class="settings-panel"><h2>{{ __('Publication consent') }}</h2><p>{{ __('Publication consent is a declaration by the signed-in account. Discovery is not available yet.') }}</p>
            @if($publicationConsent?->consented_at && ! $publicationConsent?->withdrawn_at)
                <form method="POST" action="{{ route('profile.publication-consent') }}">@csrf<input type="hidden" name="return_to" value="privacy"><input type="hidden" name="action" value="withdraw"><button class="settings-action baham-interactive" type="submit">{{ __('Withdraw publication consent') }}</button></form>
            @else
                <form method="POST" action="{{ route('profile.publication-consent') }}">@csrf<input type="hidden" name="return_to" value="privacy"><input type="hidden" name="action" value="grant"><label class="profile-check"><input type="checkbox" name="candidate_declaration" value="1" required>{{ __('I am the adult candidate and I consent to publication of my profile when discovery becomes available.') }}</label><button class="settings-action baham-interactive" type="submit">{{ __('Save publication consent') }}</button></form>
            @endif
        </section>
    @elseif($settingsSection === 'security')
        @if(request('action') === 'password')
            <section class="settings-panel" id="password"><a class="text-link" href="{{ route('settings.edit', ['section' => 'security']) }}">{{ __('settings.security') }}</a><h2>{{ __('member.change_password') }}</h2><p>{{ __('member.password_help') }}</p>
                <form method="POST" action="{{ route('settings.password') }}" class="account-form member-password-form" data-account-form>@csrf @method('PUT')
                    <x-identity-field name="current_password" :label="__('otp.current_password')" type="password" autocomplete="current-password" error-bag="passwordUpdate" />
                    <x-identity-field name="password" :label="__('account.new_password')" type="password" autocomplete="new-password" error-bag="passwordUpdate" />
                    <x-identity-field name="password_confirmation" :label="__('identity.password_confirmation')" type="password" autocomplete="new-password" error-bag="passwordUpdate" />
                    <p class="field-help">{{ __('identity.password_hint') }}</p><button class="button baham-interactive" type="submit">{{ __('member.change_password') }}</button>
                </form>
            </section>
        @else
            <section class="settings-action-card"><x-profile-icon name="lock" /><div><h2>{{ __('member.change_password') }}</h2><p>{{ __('member.password_help') }}</p></div><a class="settings-action" href="{{ route('settings.edit', ['section' => 'security', 'action' => 'password']) }}">{{ __('member.change_password') }}</a></section>
            <section class="settings-action-card"><x-profile-icon name="shield-check" /><div><h2>{{ __('Two-factor authentication') }}</h2><p>{{ $twoFactorEnabled ? __('settings.two_factor_enabled') : __('settings.two_factor_disabled') }}</p></div><a class="settings-action" href="{{ route('member.security') }}">{{ __('Manage two-factor authentication') }}</a></section>
            @include('profiles.settings-sessions')
        @endif
    @elseif($settingsSection === 'notifications')
        <p class="settings-note">{{ __('settings.notifications_help') }}</p>
        <form method="POST" action="{{ route('profile.section.update', 'notifications') }}">@csrf @method('PUT')
            <div class="settings-notification-grid">
                @foreach(['Matchmaking activity' => ['new_match', 'new_interest', 'profile_view', 'mutual_match', 'photo_access', 'contact_unlock'], 'Membership & services' => ['membership', 'case_updates', 'promotional'], 'Communication channels' => ['email', 'sms', 'whatsapp'], 'Essential notifications' => ['payment']] as $title => $names)
                    <section class="settings-panel"><div class="settings-panel-heading"><span class="settings-card-icon"><x-profile-icon :name="['Matchmaking activity' => 'users-round', 'Membership & services' => 'award', 'Communication channels' => 'mail', 'Essential notifications' => 'shield-check'][$title]" /></span><h2>{{ __($title) }}</h2></div>@foreach($names as $name) @php($field = \App\Modules\Profiles\ProfileFields::fields('notifications')[$name])<x-profile-editor-field :field="$field" :name="$name" section="notifications" :value="old('_profile_section') === 'notifications' ? old($name) : ($editorValues['notifications'][$name] ?? null)" /> @endforeach @if($title === 'Essential notifications')<p><strong>{{ __('settings.security_alerts') }}</strong></p><p><strong>{{ __('settings.identity_decisions') }}</strong></p><p>{{ __('settings.essential_notice') }}</p>@endif</section>
                @endforeach
            </div>
            <div class="settings-actions"><a class="settings-action" href="{{ route('settings.edit', ['section' => 'notifications']) }}">{{ __('Cancel') }}</a><button class="button baham-interactive" type="submit">{{ __('settings.save_changes') }}</button></div>
        </form>
    @elseif($settingsSection === 'blocked')
        @if($syntheticBlocks !== null)
            <section class="settings-panel"><h2>{{ __('settings.blocked_members') }}</h2><p>{{ __('search_profiles.notice') }}</p>@forelse($syntheticBlocks as $block)<div class="settings-blocked-explanation"><strong>{{ $block['profile_id'] }}</strong><form method="post" action="{{ route('discovery.search.unblock', $block['block_id']) }}">@csrf @method('DELETE')<button class="settings-action baham-interactive" type="submit">{{ __('search_profiles.unblock') }}</button></form></div>@empty<p>{{ __('search_profiles.no_blocks') }}</p>@endforelse</section>
        @else
            <section class="settings-panel"><div class="settings-blocked-grid"><div class="settings-empty"><x-profile-icon name="ban" /><h2>{{ __('settings.blocked_members') }}</h2><p>{{ __('settings.blocked_unavailable') }}</p></div><div class="settings-blocked-explanation"><h2>{{ __('settings.blocking_planned_title') }}</h2><ul><li>{{ __('settings.blocking_planned_discovery') }}</li><li>{{ __('settings.blocking_planned_interest') }}</li><li>{{ __('settings.blocking_planned_photos') }}</li><li>{{ __('settings.blocking_planned_interactions') }}</li></ul><p>{{ __('settings.blocking_external') }}</p></div></div></section>
        @endif
    @else
        <section class="settings-action-card"><x-profile-icon name="download" /><div><h2>{{ __('Download personal data') }}</h2><p>{{ __('Download your account, profile and settings data as JSON.') }}</p></div><button class="settings-action baham-interactive" type="button" data-settings-dialog-trigger="settings-export-dialog" hidden>{{ __('Download personal data') }}</button>
            <dialog open class="settings-dialog" id="settings-export-dialog" aria-labelledby="settings-export-title" data-settings-dialog><h2 id="settings-export-title">{{ __('Download personal data') }}</h2><form method="POST" action="{{ route('profile.export') }}">@csrf<input type="hidden" name="_settings_action" value="export"><label for="profile-export-password">{{ __('Current password') }}</label><input id="profile-export-password" type="password" name="current_password" required autocomplete="current-password">@if(old('_settings_action') === 'export') @error('current_password')<p class="field-error">{{ $message }}</p>@enderror @endif<div class="settings-dialog-actions"><button class="settings-action baham-interactive" type="button" data-settings-dialog-close hidden>{{ __('Cancel') }}</button><button class="settings-action baham-interactive" type="submit">{{ __('Download personal data') }}</button></div></form></dialog>
        </section>
        <section class="settings-action-card"><x-profile-icon name="clock" /><div><h2>{{ __('Deactivate account') }}</h2><p>{{ __('Take a break. Your profile will be hidden. Sign in and explicitly reactivate your account when you return.') }}</p></div><button class="settings-action baham-interactive" type="button" data-settings-dialog-trigger="settings-deactivate-dialog" hidden>{{ __('Deactivate account') }}</button>
            <dialog open class="settings-dialog" id="settings-deactivate-dialog" aria-labelledby="settings-deactivate-title" data-settings-dialog><h2 id="settings-deactivate-title">{{ __('Deactivate account') }}</h2><form method="POST" action="{{ route('member.deactivate') }}">@csrf<input type="hidden" name="_settings_action" value="deactivate"><label for="profile-deactivate-password">{{ __('Current password') }}</label><input id="profile-deactivate-password" type="password" name="current_password" autocomplete="current-password" required>@if(old('_settings_action') === 'deactivate') @error('current_password')<p class="field-error">{{ $message }}</p>@enderror @endif<label class="profile-check"><input type="checkbox" name="confirm" value="1" required>{{ __('I want to deactivate my account.') }}</label>@if(old('_settings_action') === 'deactivate') @error('confirm')<p class="field-error">{{ $message }}</p>@enderror @endif<div class="settings-dialog-actions"><button class="settings-action baham-interactive" type="button" data-settings-dialog-close hidden>{{ __('Cancel') }}</button><button class="settings-action baham-interactive" type="submit">{{ __('Confirm deactivation') }}</button></div></form></dialog>
        </section>
        <section class="settings-action-card settings-danger" id="delete-account"><x-profile-icon name="ban" /><div><h2>{{ __('settings.deletion') }}</h2><p>{{ __('member.deletion_help') }}</p></div>
            @if($accountDeletionEnabled)<button class="settings-danger-button baham-interactive" type="button" data-settings-dialog-trigger="settings-delete-dialog" hidden>{{ __('member.deletion_submit') }}</button><dialog open class="settings-dialog" id="settings-delete-dialog" aria-labelledby="settings-delete-title" data-settings-dialog><h2 id="settings-delete-title">{{ __('settings.deletion') }}</h2><p>{{ __('member.deletion_help') }}</p><form method="POST" action="{{ route('settings.deletion') }}" class="account-form" data-account-form>@csrf @method('DELETE')<input type="hidden" name="_settings_action" value="delete"><x-identity-field id="deletion-password" name="password" :label="__('settings.password')" type="password" autocomplete="current-password" /><div class="check-field"><input id="confirm" name="confirm" type="checkbox" value="1" required aria-describedby="confirm-error"><label for="confirm">{{ __('member.deletion_confirm') }}</label></div><p id="confirm-error" class="field-error">@error('confirm'){{ $message }}@enderror</p>@error('password')<p class="field-error">{{ $message }}</p>@enderror<div class="settings-dialog-actions"><button class="settings-action baham-interactive" type="button" data-settings-dialog-close hidden>{{ __('Cancel') }}</button><button type="submit" class="settings-danger-button baham-interactive">{{ __('member.deletion_submit') }}</button></div></form></dialog>@else<p class="notice" role="status">{{ __('member.deletion_unavailable') }}</p>@endif
        </section>
        <span data-settings-dialog-errors="{{ old('_settings_action', '') }}" hidden></span>
    @endif
    </div>
</x-member-shell>
@endsection

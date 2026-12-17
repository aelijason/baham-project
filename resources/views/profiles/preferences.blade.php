@extends('layouts.app')
@section('title', __('match_preferences.title').' — Baham')
@section('content')
<div class="member-shell"><main class="member-content match-preferences" data-profile-choices data-choice-help="{{ __('profile_editor.choice_help') }}" data-reset-toast-title="{{ __('match_preferences.reset_done_title') }}" data-reset-toast-message="{{ __('match_preferences.reset_done_message') }}">
    <nav class="profile-breadcrumb" aria-label="{{ __('profile_editor.breadcrumb') }}"><a href="{{ route('member.home') }}">{{ __('member.dashboard') }}</a><span aria-hidden="true">›</span><span>{{ __('profile.preferences') }}</span></nav>
    <div class="match-preferences-layout"><div class="match-preferences-main">
    <header class="match-preferences-heading">
        <span class="match-preferences-icon"><x-profile-icon name="heart-handshake" /></span>
        <div><p class="eyebrow">{{ __('profile.preferences') }}</p><h1>{{ __('match_preferences.title') }}</h1><p>{{ __('match_preferences.intro') }}</p></div>
        @if($preference && ! session()->hasOldInput())<span class="profile-saved-badge" data-preferences-saved>{{ __('Saved') }}</span>@endif
    </header>
    <div class="match-preferences-note"><x-profile-icon name="info" /><p>{{ __('match_preferences.availability') }}</p></div>
    <form method="POST" action="{{ route('profile.section.update', 'partner') }}" class="match-preferences-form" data-profile-section-form="partner">
        @csrf @method('PUT')<input type="hidden" name="_profile_section" value="partner">
        @php
            $fields = \App\Modules\Profiles\ProfileFields::fields('partner');
            $groups = [
                'essentials' => ['looking_for', 'age_max', 'height_max', 'marital_statuses', 'accept_children'],
                'location' => ['countries', 'religions', 'sects', 'ethnicities', 'overseas'],
                'lifestyle' => ['education_levels', 'professions', 'employment_statuses'],
                'expectations' => ['expectations'],
            ];
            $groupTitles = ['essentials' => 'essentials', 'location' => 'location', 'lifestyle' => 'lifestyle', 'expectations' => 'expectations'];
            $groupHelp = ['essentials' => 'essentials_help', 'location' => 'location_help', 'lifestyle' => 'lifestyle_help', 'expectations' => 'expectations_help'];
            $groupIcons = ['essentials' => 'user-round', 'location' => 'map-pin', 'lifestyle' => 'graduation-cap', 'expectations' => 'heart-handshake'];
        @endphp
        <div class="match-preferences-grid">
            @foreach($groups as $title => $names)
                <section class="match-preferences-card match-preferences-{{ $title }}" aria-labelledby="match-group-{{ $loop->index }}">
                    <header><span class="match-preferences-card-icon"><x-profile-icon :name="$groupIcons[$title]" /></span><div><h2 id="match-group-{{ $loop->index }}">{{ __('match_preferences.'.$groupTitles[$title]) }}</h2><p>{{ __('match_preferences.'.$groupHelp[$title]) }}</p></div></header>
                    <div class="profile-editor-grid">
                        @foreach($names as $name)
                            @php($field = $fields[$name])
                            <x-profile-editor-field :field="$field" :name="$name" section="partner" :value="$editorValues['partner'][$name] ?? null" />
                            @if($name === 'age_max' && (int) ($editorValues['partner']['age_max'] ?? 0) > 80)<p class="match-preferences-legacy-note" role="status">{{ __('match_preferences.age_legacy_notice') }}</p>@endif
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        <p data-sect-cleared role="status" hidden>{{ __('match_preferences.sect_cleared') }}</p>
        <footer class="match-preferences-actions"><p>{{ __('match_preferences.save_help') }}</p><div><button class="baham-button baham-button--secondary baham-interactive" type="button" data-preferences-reset data-confirm="{{ __('match_preferences.reset_confirm') }}">{{ __('match_preferences.reset') }}</button><button type="submit" name="intent" value="save" class="profile-save-next baham-interactive"><x-profile-icon name="check" />{{ __('match_preferences.save') }}</button></div></footer>
    </form>
    <dialog class="preference-reset-dialog" aria-labelledby="preference-reset-title" aria-describedby="preference-reset-description" data-preference-reset-dialog>
        <span class="preference-reset-dialog-icon"><x-registration-icon name="refresh" /></span>
        <h2 id="preference-reset-title">{{ __('match_preferences.reset_title') }}</h2>
        <p id="preference-reset-description">{{ __('match_preferences.reset_description') }}</p>
        <div class="preference-reset-dialog-actions">
            <button type="button" class="preference-reset-cancel baham-interactive" data-preference-reset-cancel autofocus>{{ __('match_preferences.cancel') }}</button>
            <button type="button" class="preference-reset-confirm baham-interactive" data-preference-reset-confirm>{{ __('match_preferences.reset') }}</button>
        </div>
    </dialog>
    </div><aside class="match-preferences-tips" aria-labelledby="preference-tips-title"><h2 id="preference-tips-title">{{ __('match_preferences.tips_title') }}</h2><ul><li>{{ __('match_preferences.tip_priority') }}</li><li>{{ __('match_preferences.tip_optional') }}</li><li>{{ __('match_preferences.tip_update') }}</li></ul></aside></div>
</main></div>
@endsection

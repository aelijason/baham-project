@props(['url', 'compact' => false])

<details class="profile-search-detail-action saved-profile-remove" data-enhance-dialog data-dialog-focus-cancel>
    <summary @class(['baham-button baham-button--sm baham-interactive', 'baham-button--secondary profile-search-card-save' => $compact, 'baham-button--outline-burgundy' => ! $compact]) title="{{ __('saved_profiles.remove') }}">
        <x-registration-icon name="sidebar-bookmark" />
        <span @class(['sr-only' => $compact])>{{ __('saved_profiles.remove') }}</span>
    </summary>
    <p>{{ __('saved_profiles.confirm_remove') }}</p>
    <form method="post" action="{{ $url }}">
        @csrf
        @method('DELETE')
        <x-button variant="burgundy" type="submit">{{ __('saved_profiles.remove') }}</x-button>
    </form>
</details>

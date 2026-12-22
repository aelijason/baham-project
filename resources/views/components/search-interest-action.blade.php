@props(['profileId', 'card' => false, 'origin' => null])

<details @class(['profile-search-detail-action', 'profile-search-card-interest' => $card, 'profile-search-detail-interest' => ! $card]) data-enhance-dialog>
    <summary @class(['baham-button baham-button--gold baham-interactive', 'baham-button--sm' => $card])>
        <x-registration-icon name="send" />{{ __('search_profiles.send_interest') }}
    </summary>
    <p>{{ __('search_profiles.interest_explanation') }}</p>
    <form method="post" action="{{ route('discovery.interests.store', ['profileId' => $profileId, 'from' => $origin]) }}">
        @csrf
        <label><input type="checkbox" name="confirm" value="1" required> {{ __('search_profiles.interest_confirm') }}</label>
        <x-button variant="gold" type="submit">{{ __('search_profiles.send_interest') }}</x-button>
    </form>
</details>

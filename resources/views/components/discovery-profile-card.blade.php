@props(['result', 'profileUrl', 'recommendations' => false, 'removeUrl' => null, 'savedAt' => null])
@inject('searchLabels', 'App\Modules\Discovery\SyntheticSearchLabels')
@php($origin = $removeUrl ? 'saved-profiles' : ($recommendations ? 'recommendations' : null))
@php($actionParameters = ['profileId' => $result['id'], 'from' => $origin])

<article class="profile-search-card">
    <div class="profile-search-card-media">
        @if($result['photo_id'])
            <img src="{{ route('discovery.photos.image', ['profileId' => $result['id'], 'photo' => $result['photo_id']]) }}" alt="{{ __('search_profiles.authorized_photo') }}" loading="lazy" width="640" height="480">
        @else
            <div class="profile-search-placeholder" aria-label="{{ __('search_profiles.photo_private') }}">
                <x-profile-icon name="user-round" />
                <span class="profile-search-placeholder-lock"><x-profile-icon name="lock" /></span>
                <span class="sr-only">{{ __('search_profiles.photo_private') }}</span>
            </div>
        @endif
    </div>
    <div class="profile-search-card-body">
        <h2>{{ $result['name'] === $result['id'] ? __('search_profiles.private_member_label') : $result['name'] }}<span> · {{ $result['age'] }} {{ __('search_profiles.years') }}</span></h2>
        @if($result['city'] || $result['country'])<p class="profile-search-card-location"><x-profile-icon name="map-pin" />{{ $result['city'] ? $searchLabels->value('city', $result['city']).($result['country'] ? ', ' : '') : '' }}{{ $searchLabels->value('country', $result['country']) }}</p>@endif
        @if($result['review_badge'])<span class="profile-search-review-badge" title="{{ __('review_badge.'.$result['review_badge'].'_help') }}"><x-profile-icon name="badge-check" />{{ __('review_badge.'.$result['review_badge']) }}</span>@endif
        @if($result['education'])<p class="profile-search-card-detail"><x-profile-icon name="graduation-cap" />{{ $searchLabels->value('education', $result['education']) }}</p>@endif
        @if($result['profession'])<p class="profile-search-card-detail"><x-profile-icon name="briefcase-business" />{{ $searchLabels->value('profession', $result['profession']) }}</p>@endif
        @if($result['marital_status'])<p class="profile-search-card-detail"><x-profile-icon name="heart" />{{ $searchLabels->value('marital_status', $result['marital_status']) }}</p>@endif
        @if($result['height'])<p class="profile-search-card-detail"><x-profile-icon name="ruler" />{{ $searchLabels->value('height_max', $result['height']) }}</p>@endif
        @if($savedAt)
            @php($savedDate = \Illuminate\Support\Carbon::parse($savedAt)->locale(app()->getLocale()))
            <p class="profile-search-card-detail"><x-registration-icon name="calendar" /><time datetime="{{ $savedDate->toIso8601String() }}">{{ __('saved_profiles.saved_on', ['date' => $savedDate->isoFormat('ll')]) }}</time></p>
        @endif
    </div>
    <div class="profile-search-card-actions">
        <x-button variant="secondary" size="sm" :href="$profileUrl" class="profile-search-card-view">{{ __('search_profiles.view_profile') }}</x-button>
        @if($removeUrl)
            <x-remove-saved-profile :url="$removeUrl" compact />
        @else
            <form method="post" action="{{ route($result['saved'] ? 'discovery.search.unsave' : 'discovery.search.save', $actionParameters) }}">@csrf @if($result['saved'])@method('DELETE')@endif
            <x-button variant="secondary" size="sm" type="submit" class="profile-search-card-save" aria-pressed="{{ $result['saved'] ? 'true' : 'false' }}" aria-label="{{ __('search_profiles.'.($result['saved'] ? 'unsave_profile' : 'save_profile')) }}" title="{{ __('search_profiles.'.($result['saved'] ? 'unsave_profile' : 'save_profile')) }}"><x-registration-icon name="sidebar-bookmark" /></x-button>
            </form>
        @endif
        @if($result['can_send_interest'] && ! $result['interest_status'])
            <x-search-interest-action :profile-id="$result['id']" :origin="$origin" card />
        @elseif($result['interest_status'])
            <span class="profile-search-card-status">{{ __('search_profiles.interest_'.$result['interest_status']) }}</span>
        @else
            <span class="profile-search-card-status" aria-label="{{ __('search_profiles.interest_unavailable') }}" title="{{ __('search_profiles.interest_unavailable') }}">{{ __('search_profiles.interest_unavailable_short') }}</span>
        @endif
    </div>
</article>

@extends('layouts.app')
@inject('searchLabels', 'App\Modules\Discovery\SyntheticSearchLabels')
@section('title', __('search_profiles.title').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.title')" :show-heading="false">
    <div class="profile-search-page profile-search-detail-page" data-pending-message="{{ __('search_profiles.pending_action') }}" data-dialog-close-label="{{ __('Cancel') }}">
        @php($backLabel = __(match(true) { $fromRecommendations => 'recommended_matches.back', $fromInterests => 'interest_requests.back', $fromSavedProfiles => 'saved_profiles.back', default => 'search_profiles.back_search' }))
        @php($actionOrigin = $fromRecommendations ? 'recommendations' : ($fromSavedProfiles ? 'saved-profiles' : null))
        <a class="profile-search-back-link" href="{{ $backSearch }}"><x-profile-icon name="arrow-left" />{{ $backLabel }}</a>
        @if($errors->any())<div class="notice" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if($profile)
            <article class="profile-search-detail-overview">
                <div class="profile-search-detail-photo">
                    @if($profile['photo_id'])
                        <img src="{{ route('discovery.photos.image', ['profileId' => $profile['id'], 'photo' => $profile['photo_id']]) }}" alt="{{ __('search_profiles.authorized_photo') }}" width="640" height="800">
                    @else
                        <div class="profile-search-placeholder"><x-profile-icon name="user-round" /><span class="profile-search-placeholder-lock"><x-profile-icon name="lock" /></span><span>{{ __('search_profiles.photo_private') }}</span></div>
                    @endif
                </div>
                <div class="profile-search-detail-summary">
                    <div class="profile-search-detail-title">
                    <div><h1>{{ $profile['name'] === $profile['id'] ? __('search_profiles.private_member_label') : $profile['name'] }}</h1></div>
                        @if($profile['review_badge'])<span class="identity-outcome-badge" title="{{ __('review_badge.'.$profile['review_badge'].'_help') }}"><x-profile-icon name="badge-check" />{{ __('review_badge.'.$profile['review_badge']) }}</span>@endif
                    </div>
                    <div class="profile-search-detail-facts">
                        <p class="profile-search-detail-fact"><x-profile-icon name="calendar" />{{ $profile['age'] }} {{ __('search_profiles.years') }}</p>
                        @if($profile['city'] || $profile['country'])<p class="profile-search-detail-fact"><x-profile-icon name="map-pin" />@if($profile['city']){{ $searchLabels->value('city', $profile['city']) }}@if($profile['country']), @endif @endif{{ $searchLabels->value('country', $profile['country']) }}</p>@endif
                        @if(filled($profile['sect']))<p class="profile-search-detail-fact"><x-profile-icon name="book-open" />{{ $searchLabels->value('sect', $profile['sect']) }}</p>@endif
                        @if(filled($profile['education']))<p class="profile-search-detail-fact"><x-profile-icon name="graduation-cap" />{{ $searchLabels->value('education', $profile['education']) }}</p>@endif
                    </div>
                </div>
                    <div class="profile-search-detail-actions">
                        @if($profile['interest_status'])
                            <p class="profile-search-card-status">{{ __('search_profiles.interest_status') }}: {{ __('search_profiles.interest_'.$profile['interest_status']) }} · <a href="{{ route('discovery.interests') }}">{{ __('search_profiles.interests') }}</a></p>
                        @elseif($profile['can_send_interest'])
                            <x-search-interest-action :profile-id="$profile['id']" :origin="$actionOrigin" />
                        @else
                            <span class="profile-search-card-status">{{ __('search_profiles.interest_unavailable') }}</span>
                        @endif
                        <form method="post" action="{{ route($profile['saved'] ? 'discovery.search.unsave' : 'discovery.search.save', ['profileId' => $profile['id'], 'from' => $actionOrigin]) }}">@csrf @if($profile['saved'])@method('DELETE')@endif<x-button variant="secondary" type="submit"><x-registration-icon name="sidebar-bookmark" />{{ __('search_profiles.'.($profile['saved'] ? 'unsave_profile' : 'save_profile')) }}</x-button></form>
                        @if($profile['photo_status'] === 'approved' && $profile['photo_permitted'])
                            <x-button variant="secondary" :href="route('discovery.photos', $profile['id'])"><x-profile-icon name="images" />{{ __('search_profiles.view_photos') }}</x-button>
                        @elseif($profile['photo_status'])
                            <p class="profile-search-card-status">{{ __('search_profiles.photo_request_status') }}: {{ __('search_profiles.photo_'.$profile['photo_status']) }} · <a href="{{ route('discovery.photo-requests') }}">{{ __('search_profiles.photo_requests') }}</a></p>
                        @elseif($profile['photo_permitted'])
                            <details class="profile-search-detail-action" data-enhance-dialog><summary class="baham-button baham-button--secondary baham-interactive"><x-profile-icon name="images" />{{ __('search_profiles.request_photos') }}</summary><p>{{ __('search_profiles.photo_request_explanation') }}</p><form method="post" action="{{ route('discovery.photo-requests.store', $profile['id']) }}">@csrf<label><input type="checkbox" name="confirm" value="1" required> {{ __('search_profiles.photo_confirm') }}</label><x-button variant="emerald" type="submit">{{ __('search_profiles.request_photos') }}</x-button></form></details>
                        @endif
                    </div>
            </article>

            <p class="profile-search-notice profile-search-detail-privacy"><x-profile-icon name="lock" />{{ __('search_profiles.detail_privacy') }}</p>
            @if($visitReceipt)
                <form method="post" action="{{ route('discovery.profile-visitors.store', ['profileId' => $profile['id'], 'from' => $fromInterests ? 'interests' : $actionOrigin]) }}" class="profile-visit-form" aria-describedby="profile-visit-help">
                    @csrf
                    <input type="hidden" name="visit_receipt" value="{{ $visitReceipt }}">
                    <p id="profile-visit-help">{{ __('profile_visitors.share_help') }}</p>
                    <x-button variant="secondary" size="sm" type="submit" name="confirm" value="1">{{ __('profile_visitors.count_visit') }}</x-button>
                </form>
            @endif

            <div class="profile-search-detail-grid">
                <details open class="profile-search-filters profile-search-detail-section"><summary><span class="profile-search-detail-section-icon"><x-profile-icon name="user-round" /></span><h2>{{ __('search_profiles.personal_details') }}</h2><x-profile-icon name="chevron-down" /></summary><dl class="profile-search-details">
                    <div><dt>{{ __('search_profiles.age_label') }}</dt><dd>{{ $profile['age'] }} {{ __('search_profiles.years') }}</dd></div>
                    @if($profile['city'] || $profile['country'])<div><dt>{{ __('search_profiles.location') }}</dt><dd>@if($profile['city']){{ $searchLabels->value('city', $profile['city']) }}@if($profile['country']), @endif @endif{{ $searchLabels->value('country', $profile['country']) }}</dd></div>@endif
                    @foreach(['gender', 'marital_status', 'height', 'religion', 'sect'] as $field)@if(filled($profile[$field]))<div><dt>{{ __('search_profiles.'.(in_array($field, ['height', 'gender']) ? $field.'_label' : $field)) }}</dt><dd>{{ $field === 'gender' ? __('search_profiles.gender_'.$profile[$field]) : ($field === 'height' ? $searchLabels->value('height_max', $profile[$field]) : $searchLabels->value($field, $profile[$field])) }}</dd></div>@endif @endforeach
                </dl></details>
                @if(filled($profile['education']) || filled($profile['profession']) || filled($profile['employment_status']))<details open class="profile-search-filters profile-search-detail-section"><summary><span class="profile-search-detail-section-icon"><x-profile-icon name="graduation-cap" /></span><h2>{{ __('search_profiles.education_profession') }}</h2><x-profile-icon name="chevron-down" /></summary><dl class="profile-search-details">@foreach(['education', 'profession', 'employment_status'] as $field)@if(filled($profile[$field]))<div><dt>{{ __('search_profiles.'.$field) }}</dt><dd>{{ $searchLabels->value($field, $profile[$field]) }}</dd></div>@endif @endforeach</dl></details>@endif
                @foreach($profile['disclosures'] ?? [] as $section => $fields)<details open class="profile-search-filters profile-search-detail-section"><summary><span class="profile-search-detail-section-icon"><x-profile-icon :name="match($section) { 'family' => 'users-round', 'lifestyle' => 'sparkles', 'partner' => 'heart', default => 'book-open' }" /></span><h2>{{ __('search_profiles.disclosure_'.$section) }}</h2><x-profile-icon name="chevron-down" /></summary><dl class="profile-search-details">@foreach($fields as $field)<div><dt>{{ __($field['label']) }}</dt><dd>{{ implode(', ', array_map(fn ($value) => $searchLabels->text((string) $value), $field['values'])) }}</dd></div>@endforeach</dl></details>@endforeach
            </div>

            <div class="profile-search-detail-secondary-actions">
                <details class="profile-search-detail-action" data-enhance-dialog><summary class="baham-button baham-button--outline-burgundy baham-interactive"><x-profile-icon name="ban" />{{ __('search_profiles.block_member') }}</summary><p>{{ __('search_profiles.block_explanation') }}</p><form method="post" action="{{ route('discovery.search.block', $profile['id']) }}">@csrf<label><input type="checkbox" name="confirm" value="1" required> {{ __('search_profiles.block_confirm') }}</label><x-button variant="burgundy" type="submit">{{ __('search_profiles.block_member') }}</x-button></form></details>
                <details class="profile-search-detail-action" data-report-fallback @if($errors->has('reason') || $errors->has('description') || $errors->has('report')) open @endif><summary class="baham-button baham-button--secondary baham-interactive"><x-profile-icon name="flag" />{{ __('search_profiles.report_member') }}</summary><p>{{ __('search_profiles.report_confidential') }}</p><form method="post" action="{{ route('discovery.search.report', $profile['id']) }}" data-report-form>@csrf<label>{{ __('search_profiles.report_reason') }}<select name="reason" required><option value="">{{ __('search_profiles.report_select') }}</option>@foreach(\App\Modules\Discovery\SyntheticMemberReportController::REASONS as $reason)<option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ __('search_profiles.reason_'.$reason) }}</option>@endforeach</select></label><label>{{ __('search_profiles.report_description') }}<textarea name="description" maxlength="500">{{ old('description') }}</textarea></label><x-button variant="emerald" type="submit">{{ __('search_profiles.report_submit') }}</x-button></form></details>
                <button class="baham-button baham-button--secondary baham-interactive" type="button" data-report-open aria-haspopup="dialog" aria-controls="report-profile-dialog" hidden>{{ __('search_profiles.report_member') }}</button>
            </div>
            <dialog id="report-profile-dialog" class="profile-search-report-dialog" aria-labelledby="report-profile-title" data-report-dialog><h2 id="report-profile-title">{{ __('search_profiles.report_member') }}</h2><p>{{ __('search_profiles.report_confidential') }}</p><div data-report-content></div><button class="baham-button baham-button--secondary baham-interactive" type="button" data-report-close>{{ __('Cancel') }}</button></dialog>
        @else
            <section class="profile-search-empty"><h1>{{ __('search_profiles.profile_unavailable') }}</h1><a href="{{ $backSearch }}">{{ $backLabel }}</a></section>
        @endif
    </div>
</x-member-shell>
@endsection

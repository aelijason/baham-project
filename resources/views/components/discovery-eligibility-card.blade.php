@props([
    'reasons' => [],
    'missingProfileFields' => [],
    'pendingPhotoReview' => false,
    'rejectedPhotoReason' => null,
])
@php
    $firstMissingSection = null;
    foreach ($missingProfileFields as $section => $fields) {
        if (in_array(false, $fields, true)) {
            $firstMissingSection = $section;
            break;
        }
    }
    $profileUrl = route('profile.edit').'#profile-section-'.($firstMissingSection ?? 'basic');
@endphp

@if($reasons !== [])
    <section class="profile-search-eligibility" aria-labelledby="profile-search-eligibility-title">
        <header class="profile-search-eligibility-heading">
            <span class="profile-search-eligibility-emblem" aria-hidden="true"><x-profile-icon name="eye-off" /></span>
            <div>
                <h2 id="profile-search-eligibility-title">{{ __('search_profiles.eligibility_title') }}</h2>
                <p>{{ __('search_profiles.eligibility_summary') }}</p>
            </div>
        </header>

        <ul class="profile-search-eligibility-list">
            @foreach($reasons as $reason)
                @php
                    $photoStep = $reason === 'photo' ? ($pendingPhotoReview ? 'photo_pending' : ($rejectedPhotoReason ? 'photo_rejected' : 'photo')) : null;
                    $step = $photoStep ?? $reason;
                    $iconState = $reason === 'photo' && $pendingPhotoReview ? 'photo-pending' : ($reason === 'photo' && $rejectedPhotoReason ? 'photo-rejected' : $reason);
                    $icon = match($reason) {
                        'adult' => 'calendar-clock',
                        'profile' => 'file-text',
                        'email' => 'mail',
                        'photo' => $pendingPhotoReview ? 'clock' : 'camera',
                        'consent' => 'badge-check',
                        'inactive', 'blocked' => 'message-circle',
                        'paused' => 'pause-circle',
                        'hidden' => 'eye',
                        default => 'shield-check',
                    };
                    $destination = match($reason) {
                        'adult' => route('profile.edit').'#profile-section-basic',
                        'profile' => $profileUrl,
                        'email' => route('verification.notice'),
                        'photo' => route('profile.edit').'#profile-section-photos',
                        'consent' => route('member.home').'#profile-visibility',
                        'paused', 'hidden' => route('settings.edit', ['section' => 'privacy']),
                        default => route('contact'),
                    };
                @endphp
                <li>
                    <a class="profile-search-eligibility-item baham-nav-card baham-interactive" href="{{ $destination }}">
                        <span class="profile-search-eligibility-icon is-{{ $iconState }}" aria-hidden="true"><x-profile-icon :name="$icon" /></span>
                        <span class="profile-search-eligibility-copy">
                            <strong>{{ __('search_profiles.eligibility_'.$step.'_title') }}</strong>
                            <span>{{ __('search_profiles.eligibility_'.$step.'_description') }}</span>
                            @if($reason === 'photo' && $rejectedPhotoReason && ! $pendingPhotoReview)
                                <small>{{ __('search_profiles.eligibility_photo_reason', ['reason' => $rejectedPhotoReason]) }}</small>
                            @endif
                        </span>
                        <span class="profile-search-eligibility-action">{{ __('search_profiles.eligibility_'.$step.'_action') }}<x-registration-icon name="arrow" data-direction="forward" /></span>
                    </a>
                </li>
            @endforeach
        </ul>

        <p class="profile-search-eligibility-note"><x-profile-icon name="lock" /><span>{{ __('search_profiles.eligibility_note') }}</span></p>
    </section>
@else
    <p class="profile-search-discoverable" role="status"><x-profile-icon name="badge-check" /><span>{{ __('search_profiles.eligibility_success') }}</span></p>
@endif

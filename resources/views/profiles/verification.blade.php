@php
    $identityEnabled = auth()->user()?->can('submit-identity-verification') ?? false;
    $identityStatus = $verification?->status ?? 'not_submitted';
    $canSubmit = ! $verification || in_array($verification->status, ['rejected', 'resubmission', 'revoked', 'photos_reviewed'], true);
    $hasBadge = (bool) auth()->user()?->identity_verified_at;
    $replacementPositions = $identityStatus === 'resubmission' ? (json_decode($verification->requested_positions ?? 'null', true) ?: ($verification->method === 'cnic' ? ['front', 'back'] : ['front', 'left', 'right'])) : [];
@endphp
<section class="identity-verification" aria-labelledby="identity-verification-title" data-identity-capture data-replacement-method="{{ $identityStatus === 'resubmission' ? $verification->method : '' }}" data-replacement-positions="{{ json_encode($replacementPositions) }}" data-wasm="{{ asset('build/mediapipe') }}" data-model="{{ asset('models/face_landmarker.task') }}" data-selected-file="{{ __('identity_verification.selected_file', ['filename' => ':filename']) }}" data-no-file="{{ __('identity_verification.no_file_selected') }}" data-camera-help="{{ __('identity_verification.camera_help') }}" data-camera-starting="{{ __('identity_verification.camera_starting') }}" data-camera-unavailable="{{ __('identity_verification.camera_unavailable') }}" data-camera-denied="{{ __('identity_verification.camera_denied') }}" data-camera-ready="{{ __('identity_verification.camera_ready') }}" data-camera-error="{{ __('identity_verification.camera_error') }}" data-capture-complete="{{ __('identity_verification.capture_complete') }}" data-camera-stopped="{{ __('identity_verification.camera_stopped') }}" data-consent-required="{{ __('identity_verification.consent_required') }}" data-file-error="{{ __('identity_verification.file_error') }}" data-upload-invalid-type="{{ __('identity_verification.upload_invalid_type') }}" data-upload-too-large="{{ __('identity_verification.upload_too_large') }}" data-submitting="{{ __('identity_verification.submitting') }}" data-guide-no-face="{{ __('identity_verification.guide_no_face') }}" data-guide-multiple-faces="{{ __('identity_verification.guide_multiple_faces') }}" data-guide-lighting="{{ __('identity_verification.guide_lighting') }}" data-guide-clarity="{{ __('identity_verification.guide_clarity') }}" data-guide-position="{{ __('identity_verification.guide_position') }}" data-guide-angle-front="{{ __('identity_verification.guide_angle_front') }}" data-guide-angle-left="{{ __('identity_verification.guide_angle_left') }}" data-guide-angle-right="{{ __('identity_verification.guide_angle_right') }}" data-guide-hold="{{ __('identity_verification.guide_hold') }}">
    <header class="identity-verification-heading">
        <span class="identity-verification-emblem" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><path d="M16 3 27 7v8c0 7-4.6 11.5-11 14C9.6 26.5 5 22 5 15V7l11-4Z" stroke="currentColor" stroke-width="1.8"/><path d="m11.5 15.5 3 3 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <div>
            <p class="eyebrow">{{ __('identity_verification.eyebrow') }}</p>
            <h1 id="identity-verification-title">{{ __('identity_verification.title') }}</h1>
            @if($identityStatus === 'not_submitted')<p>{{ __('identity_verification.subtitle') }}</p>@endif
        </div>
    </header>

    @if($canSubmit && ! $identityEnabled)
        <div class="identity-verification-notice" role="status"><p>{{ __('identity_verification.closed_notice') }}</p></div>
    @endif

    @if($identityStatus === 'not_submitted')
    <div class="identity-verification-status identity-verification-status-new" aria-live="polite">
        <strong>{{ __('identity_verification.start_title') }}</strong><p>{{ __('identity_verification.start_description') }}</p><p>{{ __('identity_verification.status') }}: {{ __('identity_verification.not_verified') }}</p>
    </div>
    @elseif(in_array($identityStatus, ['pending', 'under_review'], true))
        <section class="identity-outcome identity-outcome-pending" aria-labelledby="identity-outcome-title">
            <span class="identity-outcome-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 7v5l3 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span><div class="identity-outcome-content">
                <div class="identity-outcome-heading"><h2 id="identity-outcome-title">{{ __('identity_verification.'.($identityStatus === 'pending' ? 'submitted_title' : 'under_review_title')) }}</h2><span class="identity-outcome-badge">{{ __('identity_verification.'.($identityStatus === 'pending' ? 'submitted_status' : 'under_review_status')) }}</span></div>
                <p>{{ __('identity_verification.'.($identityStatus === 'pending' ? 'submitted_description' : 'under_review_description')) }}</p>
                @if($identityStatus === 'pending')<p>{{ __('identity_verification.pending_note') }}</p>@endif
                <dl class="identity-request-details"><div><dt>{{ __('identity_verification.request_reference') }}</dt><dd>#{{ $verification->id }}</dd></div><div><dt>{{ __('identity_verification.request_method') }}</dt><dd>{{ $verification->method === 'cnic' ? __('identity_verification.document_title') : __('identity_verification.face_title') }}</dd></div><div><dt>{{ __('identity_verification.request_submitted') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($verification->submitted_at)->translatedFormat('j F Y') }}</dd></div></dl>
                <p class="identity-outcome-privacy">{{ __('identity_verification.'.($verification->method === 'cnic' ? 'document_privacy_short' : 'face_privacy_short')) }}</p>
            </div>
        </section>
    @elseif($identityStatus === 'approved')
        <section class="identity-outcome identity-outcome-approved" aria-labelledby="identity-outcome-title">
            <span class="identity-outcome-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3 20 6v5.5c0 5-3.2 8-8 9.5-4.8-1.5-8-4.5-8-9.5V6l8-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m8 12 2.5 2.5L16 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span><div class="identity-outcome-content"><div class="identity-outcome-heading"><h2 id="identity-outcome-title">{{ __('identity_verification.approved_title_new') }}</h2><span class="identity-outcome-badge">{{ __('identity_verification.'.($hasBadge ? 'badge_active' : 'badge_inactive')) }}</span></div><p>{{ __('identity_verification.'.($verification->method === 'cnic' ? 'approved_cnic_description' : 'approved_face_description')) }}</p><p><x-review-badge :verification="$verification" :verified-at="auth()->user()->identity_verified_at" /></p><dl class="identity-request-details"><div><dt>{{ __('identity_verification.request_reference') }}</dt><dd>#{{ $verification->id }}</dd></div><div><dt>{{ __('identity_verification.request_method') }}</dt><dd>{{ $verification->method === 'cnic' ? __('identity_verification.document_title') : __('identity_verification.face_title') }}</dd></div><div><dt>{{ __('identity_verification.request_submitted') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($verification->submitted_at)->translatedFormat('j F Y') }}</dd></div><div><dt>{{ __('identity_verification.request_reviewed') }}</dt><dd>{{ $verification->reviewed_at ? \Illuminate\Support\Carbon::parse($verification->reviewed_at)->translatedFormat('j F Y') : '—' }}</dd></div></dl><p>{{ __('identity_verification.'.($hasBadge ? 'badge_approved' : 'badge_inactive_help')) }}</p><a class="text-link" href="{{ route($hasBadge ? 'profile.edit' : 'contact') }}">{{ __('identity_verification.'.($hasBadge ? 'view_profile' : 'contact_support')) }}</a></div>
        </section>
    @elseif($identityStatus === 'photos_reviewed')
        <section class="identity-outcome identity-outcome-reviewed" aria-labelledby="identity-outcome-title">
            <span class="identity-outcome-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="m8 12 2.5 2.5L16 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span><div class="identity-outcome-content"><div class="identity-outcome-heading"><h2 id="identity-outcome-title">{{ __('identity_verification.reviewed') }}</h2><span class="identity-outcome-badge">{{ __('identity_verification.reviewed') }}</span></div><p>{{ __('identity_verification.reviewed_note') }}</p><dl class="identity-request-details"><div><dt>{{ __('identity_verification.request_method') }}</dt><dd>{{ __('identity_verification.face_title') }}</dd></div><div><dt>{{ __('identity_verification.request_reviewed') }}</dt><dd>{{ $verification->reviewed_at ? \Illuminate\Support\Carbon::parse($verification->reviewed_at)->translatedFormat('j F Y') : '—' }}</dd></div></dl></div>
        </section>
    @elseif(in_array($identityStatus, ['rejected', 'revoked'], true))
        <section class="identity-outcome identity-outcome-rejected" aria-labelledby="identity-outcome-title">
            <span class="identity-outcome-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 7v6m0 4h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span><div class="identity-outcome-content"><div class="identity-outcome-heading"><h2 id="identity-outcome-title">{{ __('identity_verification.'.($identityStatus === 'revoked' ? 'revoked_title_new' : 'rejected_title_new')) }}</h2><span class="identity-outcome-badge">{{ $identityStatus === 'revoked' ? __('Revoked') : __('identity_verification.rejected') }}</span></div><p>{{ __('identity_verification.'.($identityStatus === 'revoked' ? 'revoked_description' : 'rejected_description')) }}</p><div class="identity-outcome-reason"><strong>{{ __('identity_verification.rejection_reason') }}</strong><p>{{ $verification->rejection_reason ?: '—' }}</p></div>@if($identityStatus === 'revoked')<p>{{ __('identity_verification.badge_inactive') }} · {{ $verification->reviewed_at ? \Illuminate\Support\Carbon::parse($verification->reviewed_at)->translatedFormat('j F Y') : '—' }}</p>@endif<a class="text-link" href="{{ route('contact') }}">{{ __('identity_verification.contact_support') }}</a></div>
        </section>
    @elseif($identityStatus === 'resubmission')
        <section class="identity-outcome identity-outcome-rejected" aria-labelledby="identity-outcome-title">
            <span class="identity-outcome-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M20 11a8 8 0 0 0-14.8-4L3 10m0-5v5h5m-4 3a8 8 0 0 0 14.8 4L21 14m0 5v-5h-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span><div class="identity-outcome-content"><div class="identity-outcome-heading"><h2 id="identity-outcome-title">{{ __('identity_verification.resubmission_title') }}</h2><span class="identity-outcome-badge">{{ __('identity_verification.resubmission') }}</span></div><p>{{ __('identity_verification.resubmission_note') }}</p><div class="identity-outcome-reason"><strong>{{ __('identity_verification.rejection_reason') }}</strong><p>{{ $verification->rejection_reason ?: '—' }}</p></div></div>
        </section>
    @endif

    @if($identityStatus === 'approved')
        <p>{{ __('identity_verification.'.($verification->method === 'cnic' ? 'badge_cnic_detail' : 'badge_face_detail')) }}</p>
    @elseif(in_array($identityStatus, ['rejected', 'revoked'], true))
        @if($identityStatus === 'revoked' && $verification->reviewed_at)<p>{{ __('identity_verification.revoked_on') }}: {{ \Illuminate\Support\Carbon::parse($verification->reviewed_at)->translatedFormat('j F Y') }}</p>@endif
        @if($identityEnabled)<a class="text-link" href="#identity-retry">{{ __('identity_verification.'.($identityStatus === 'revoked' ? 'verify_again' : 'try_again')) }}</a>@endif
    @endif
    @if($verificationNotifications->isNotEmpty())
        <section class="identity-outcome identity-outcome-history" aria-labelledby="identity-updates-title"><div class="identity-outcome-content"><h2 id="identity-updates-title">{{ __('identity_verification.updates_title') }}</h2><ul>@foreach($verificationNotifications as $notice)<li>{{ __('identity_verification.notice_'.$notice->event_type) }} · {{ \Illuminate\Support\Carbon::parse($notice->created_at)->translatedFormat('j M Y, H:i') }}</li>@endforeach</ul></div></section>
    @endif
    @if($verificationHistory->isNotEmpty())
        <section class="identity-outcome identity-outcome-history" aria-labelledby="identity-member-history-title">
            <div class="identity-outcome-content"><h2 id="identity-member-history-title">{{ __('identity_admin.history') }}</h2><ol>
                @foreach($verificationHistory as $event)
                    @php($eventDetails = json_decode($event->details ?? 'null', true) ?: [])
                    <li><strong>{{ __('identity_admin.event_'.$event->action) }}</strong> · {{ \Illuminate\Support\Carbon::parse($event->occurred_at)->translatedFormat('j M Y, H:i') }} · {{ __('identity_verification.submission_version', ['number' => $event->submission_version]) }}
                        @if(! empty($eventDetails['positions']))<p>{{ __('identity_verification.image_positions') }}: {{ implode(', ', array_map(fn ($position) => __('identity_admin.position_'.$position), $eventDetails['positions'])) }}</p>@endif
                        @if(! empty($eventDetails['reason']))<p>{{ $eventDetails['reason'] }}</p>@endif
                    </li>
                @endforeach
            </ol></div>
        </section>
    @endif
    @if($identityEnabled && $canSubmit)
        <form id="identity-retry" method="POST" action="{{ route('identity-verification.submit') }}" enctype="multipart/form-data" class="identity-verification-form">
            @csrf
            <fieldset class="identity-verification-methods">
                <legend>{{ __('identity_verification.choose_method') }}</legend>
                <div class="identity-verification-method-grid">
                    <label class="identity-verification-method" for="identity-method-cnic">
                        <input id="identity-method-cnic" type="radio" name="method" value="cnic" @checked($identityStatus !== 'resubmission' || $verification->method === 'cnic')>
                        <svg aria-hidden="true" viewBox="0 0 40 40" fill="none"><rect x="4" y="7" width="32" height="26" rx="4" stroke="currentColor" stroke-width="1.8"/><circle cx="14" cy="17" r="3" stroke="currentColor" stroke-width="1.8"/><path d="M8 28c1.8-3.4 3.8-5 6-5s4.2 1.6 6 5M23 15h8m-8 6h8m-8 6h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <span class="identity-method-copy"><strong>{{ __('identity_verification.document_title') }}</strong><small>{{ __('identity_verification.document_description') }}</small></span>
                    </label>
                    <label class="identity-verification-method" for="identity-method-face">
                        <input id="identity-method-face" type="radio" name="method" value="face" @checked($identityStatus === 'resubmission' && $verification->method === 'face')>
                        <svg aria-hidden="true" viewBox="0 0 40 40" fill="none"><path d="M5 13h7l3-4h10l3 4h7v19H5V13Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="20" cy="22" r="6" stroke="currentColor" stroke-width="1.8"/></svg>
                        <span class="identity-method-copy"><strong>{{ __('identity_verification.face_title') }}</strong><small>{{ __('identity_verification.face_description') }}</small></span>
                    </label>
                </div>
            </fieldset>
            @error('method')<p class="field-error">{{ $message }}</p>@enderror

            <div class="identity-method-panel" data-identity-method="cnic">
                <div class="identity-method-panel-heading"><h2>{{ __('identity_verification.document_section_title') }}</h2><p>{{ __('identity_verification.document_section_description') }}</p></div>
                <div class="identity-cnic-layout">
                    <div class="identity-upload-grid">
                        @foreach(['front' => __('identity_verification.document_front'), 'back' => __('identity_verification.document_back')] as $position => $label)
                            @php($inputId = 'identity-cnic-'.$position)
                            <div class="identity-upload-field" data-replacement-slot="cnic:{{ $position }}">
                                <label class="identity-upload-label" for="{{ $inputId }}">{{ $label }} <span data-required-marker>*</span></label>
                                <p data-requested-image hidden>{{ __('identity_verification.image_requested') }}</p>
                                <p data-existing-image hidden>{{ __('identity_verification.image_kept') }}</p>
                                <div class="identity-upload-box" data-drop-zone data-replacement-control>
                                    <svg class="identity-upload-icon" aria-hidden="true" viewBox="0 0 48 48" fill="none"><rect x="5" y="7" width="38" height="34" rx="5" stroke="currentColor" stroke-width="2"/><path d="M12 15h15M12 21h10M12 34l9-9 7 7 5-5 4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="34" cy="17" r="3" stroke="currentColor" stroke-width="2"/></svg>
                                    <div class="identity-upload-empty" data-upload-empty><strong>{{ __('identity_verification.drop_prompt') }}</strong><span>{{ __('identity_verification.file_types') }}</span></div>
                                    <div class="identity-upload-preview" data-preview hidden><img alt="" data-preview-image><div class="identity-upload-preview-details"><strong data-preview-name></strong><span data-upload-status>{{ __('identity_verification.upload_ready') }}</span></div></div>
                                    <div class="identity-upload-actions"><button type="button" class="identity-file-button baham-interactive" data-browse-file="{{ $inputId }}" data-replace-label="{{ __('identity_verification.replace_file') }}" data-browse-label="{{ __('identity_verification.browse_files') }}">{{ __('identity_verification.browse_files') }}</button><button type="button" class="identity-file-action baham-interactive" data-remove-file hidden>{{ __('identity_verification.remove_file') }}</button></div>
                                    <input class="identity-file-input" id="{{ $inputId }}" name="cnic_{{ $position }}" type="file" accept="image/jpeg,image/png,image/webp" data-upload-file data-cnic-file required aria-describedby="{{ $inputId }}-error">
                                </div>
                                <p class="identity-upload-error" id="{{ $inputId }}-error" data-file-error role="alert">@error('cnic_'.$position){{ $message }}@enderror</p>
                            </div>
                        @endforeach
                    </div>
                    <aside class="identity-verification-guidelines"><h3>{{ __('identity_verification.guidelines') }}</h3><ul>@foreach(['corners','readable','own_document'] as $rule)<li><span aria-hidden="true">✓</span>{{ __('identity_verification.guideline_'.$rule) }}</li>@endforeach</ul></aside>
                </div>
            </div>

            <div class="identity-method-panel" data-identity-method="face" hidden>
                <div class="identity-method-panel-heading"><h2>{{ __('identity_verification.face_section_title') }}</h2><p>{{ __('identity_verification.face_section_description') }}</p></div>
                <div class="identity-face-layout">
                    <section class="identity-camera" data-face-camera aria-label="{{ __('identity_verification.camera_title') }}">
                        <div class="identity-camera-intro" data-camera-intro><svg aria-hidden="true" viewBox="0 0 48 48" fill="none"><path d="M5 15h8l4-5h14l4 5h8v25H5V15Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="24" cy="27" r="8" stroke="currentColor" stroke-width="2"/></svg><h3>{{ __('identity_verification.camera_intro_title') }}</h3><p>{{ __('identity_verification.camera_intro_description') }}</p><p class="identity-camera-start-error" data-camera-start-error role="alert" aria-live="polite" hidden></p><button type="button" class="button identity-camera-start baham-interactive" data-capture-start>{{ __('identity_verification.start_camera') }}</button></div>
                        <div class="identity-camera-active" data-camera-active hidden>
                            <div class="identity-camera-steps" aria-label="{{ __('identity_verification.capture_steps') }}"><span data-step="front">1 · {{ __('identity_verification.front_view') }}</span><span data-step="left">2 · {{ __('identity_verification.left_view') }}</span><span data-step="right">3 · {{ __('identity_verification.right_view') }}</span></div>
                            <div class="identity-camera-workspace"><div class="identity-camera-preview"><div class="capture-frame" data-camera-frame><video autoplay muted playsinline aria-label="{{ __('identity_verification.camera_preview') }}"></video><div class="capture-oval" aria-hidden="true"></div></div><p class="identity-capture-message" data-capture-message role="status" aria-live="polite"></p></div><div class="identity-camera-guide"><strong data-current-step>{{ __('identity_verification.front_view') }}</strong><p data-current-instruction>{{ __('identity_verification.guide_angle_front') }}</p><small data-capture-progress>{{ __('identity_verification.capture_progress', ['count' => 0]) }}</small><button type="button" class="identity-camera-stop baham-interactive" data-capture-stop>{{ __('identity_verification.cancel_camera') }}</button></div></div>
                        </div>
                    </section>
                    <aside class="identity-verification-guidelines"><h3>{{ __('identity_verification.photo_tips_title') }}</h3><ul>@foreach(['well_lit','face_visible','no_filters'] as $rule)<li><span aria-hidden="true">✓</span>{{ __('identity_verification.photo_tip_'.$rule) }}</li>@endforeach</ul></aside>
                </div>
                <div class="identity-photo-review"><h3>{{ __('identity_verification.review_photos') }}</h3><div class="identity-photo-review-grid">
                    @foreach(['front' => __('identity_verification.front_view'), 'left' => __('identity_verification.left_view'), 'right' => __('identity_verification.right_view')] as $position => $label)
                        @php($inputId = 'identity-face-'.$position)
                        <article class="identity-photo-slot" data-photo-slot="{{ $position }}" data-replacement-slot="face:{{ $position }}"><input class="identity-file-input" id="{{ $inputId }}" name="face_{{ $position }}" type="file" accept="image/jpeg,image/png,image/webp" data-face-file="{{ $position }}" tabindex="-1" aria-hidden="true"><img data-photo-image alt="{{ $label }}" hidden><div class="identity-photo-empty" data-photo-empty><span aria-hidden="true">○</span><strong>{{ $label }}</strong><small>{{ __('identity_verification.photo_not_captured') }}</small></div><p data-requested-image hidden>{{ __('identity_verification.image_requested') }}</p><p data-existing-image hidden>{{ $label }}: {{ __('identity_verification.image_kept') }}</p><button type="button" class="identity-file-action baham-interactive" data-retake-photo="{{ $position }}" disabled>{{ __('identity_verification.retake_photo') }}</button></article>
                    @endforeach
                </div><button type="button" class="identity-file-action identity-retake-all baham-interactive" data-retake-all>{{ __('identity_verification.retake_all') }}</button></div>
            </div>
            @foreach(['face_front' => 'front', 'face_left' => 'left', 'face_right' => 'right'] as $errorField => $position)@error($errorField)<p class="identity-upload-error">{{ $message }}</p>@enderror @endforeach

            <div class="identity-privacy-block"><div><h2>{{ __('identity_verification.privacy_title') }}</h2><p data-method-privacy data-document-privacy="{{ __('identity_verification.document_privacy_short') }}" data-face-privacy="{{ __('identity_verification.face_privacy_short') }}">{{ __('identity_verification.document_privacy_short') }}</p></div><details class="identity-privacy-details"><summary>{{ __('identity_verification.privacy_summary') }}</summary><p>{{ __('identity_verification.consent_details') }}</p></details></div>
            <label class="identity-verification-consent"><input type="checkbox" name="consent" value="1" required data-verification-consent><span data-consent-copy data-document-consent="{{ __('identity_verification.consent_document') }}" data-face-consent="{{ __('identity_verification.consent_face') }}">{{ __('identity_verification.consent_document') }} <a href="{{ route('privacy') }}" target="_blank" rel="noopener">{{ __('identity_verification.privacy_policy_link') }}</a>.</span></label>
            <p class="identity-verification-error" data-form-error role="alert" hidden></p>
            <div class="identity-verification-actions"><a class="identity-cancel" href="{{ route('member.home') }}">{{ __('identity_verification.cancel') }}</a><button class="button identity-submit baham-interactive" type="submit" data-submit-verification>{{ __('identity_verification.submit') }}</button></div>
        </form>
    @endif
</section>
<script>
    (() => {
        const panel = document.currentScript.previousElementSibling;
        const form = panel?.querySelector('form');
        const radios = form?.querySelectorAll('[name="method"]');
        const update = (method) => {
            form.querySelectorAll('[data-identity-method]').forEach((item) => {
                item.hidden = item.dataset.identityMethod !== method;
                item.querySelectorAll('[data-upload-file]').forEach((input) => input.required = item.dataset.identityMethod === method && method === 'cnic');
            });
        };
        radios?.forEach((radio) => radio.addEventListener('change', () => update(radio.value)));
        if (form) update(form.querySelector('[name="method"]:checked')?.value);
    })();
</script>
@vite('resources/js/verification/identity-capture.js')



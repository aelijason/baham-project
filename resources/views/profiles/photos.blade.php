@cannot('manage-member-photo')
    <p class="profile-section-notice">{{ __('profile_editor.photo_upload_unavailable') }}</p>
@else
    <div class="gallery-summary"><strong>{{ __('profile_editor.photo_count', ['count' => $editorPhotos->count()]) }}</strong><span>{{ __('profile_editor.photo_access_help') }}</span></div>
    @if($errors->has('photos') || $errors->has('photos.*') || $errors->has('replace_photo'))
        <div class="baham-alert baham-alert-error photo-gallery-errors" role="alert">
            <x-profile-icon name="ban" />
            <div>@error('photos')<p>{{ $message }}</p>@enderror @error('photos.*')<p>{{ $message }}</p>@enderror @error('replace_photo')<p>{{ $message }}</p>@enderror</div>
        </div>
    @endif
    <div class="profile-photo-gallery profile-photo-slots" aria-label="{{ __('profile_editor.photo_gallery') }}">
        @for($slot = 0; $slot < 6; $slot++)
            @php
                $photo = $editorPhotos->values()->get($slot);
            @endphp
            <article @class(['gallery-photo-slot', 'is-empty' => ! $photo]) data-gallery-slot="{{ $slot }}" @if($photo) data-photo-id="{{ $photo->id }}" @endif>
                <div class="gallery-photo-frame">
                    @if($photo)
                        <img class="gallery-saved-photo" data-saved-photo src="{{ route('profile.photos.show', $photo->id) }}" alt="{{ __('profile_editor.photo_saved_alt') }}" width="400" height="400" loading="lazy">
                        <div class="gallery-photo-topline">
                            @if($photo->is_primary)
                                <span class="gallery-primary-badge"><x-profile-icon name="star" />{{ __('profile_editor.photo_primary') }}</span>
                            @else
                                <form action="{{ route('profile.photos.primary', $photo->id) }}" method="POST">@csrf @method('PUT')
                                    <x-button variant="icon" size="sm" type="submit" :aria-label="__('profile_editor.photo_set_primary')" :title="__('profile_editor.photo_set_primary')"><x-profile-icon name="star" /></x-button>
                                </form>
                            @endif
                            <div class="gallery-photo-tools">
                                <x-button variant="icon" size="sm" type="button" :aria-label="__('profile_editor.photo_replace')" :title="__('profile_editor.photo_replace')" data-replace-photo="{{ $photo->id }}" data-photo-slot="{{ $slot }}"><x-profile-icon name="camera" /></x-button>
                                <details class="gallery-photo-remove">
                                    <summary class="gallery-photo-icon-button baham-interactive" aria-label="{{ __('profile_editor.photo_remove') }}" title="{{ __('profile_editor.photo_remove') }}"><x-profile-icon name="trash-2" /></summary>
                                    <div class="gallery-photo-remove-popover">
                                        <p>{{ __('profile_editor.photo_remove_prompt') }}</p>
                                        <form action="{{ route('profile.photos.destroy', $photo->id) }}" method="POST">@csrf @method('DELETE')
                                            <label><input name="confirm" type="checkbox" value="1" required>{{ __('profile_editor.photo_confirm_remove') }}</label>
                                            <x-button variant="danger" size="xs" type="submit">{{ __('profile_editor.photo_remove') }}</x-button>
                                        </form>
                                    </div>
                                </details>
                            </div>
                        </div>
                        @php
                            $statusIcon = ['approved' => 'badge-check', 'pending' => 'clock', 'rejected' => 'ban', 'revoked' => 'ban'][$photo->status] ?? 'clock';
                        @endphp
                        <div @class(['gallery-photo-status', 'is-'.$photo->status])>
                            <span class="gallery-photo-status-label"><x-profile-icon :name="$statusIcon" />{{ __('profile_editor.photo_status.'.$photo->status) }}</span>
                            @if(in_array($photo->status, ['rejected', 'revoked'], true) && $photo->review_reason)
                                <p>{{ __('profile_editor.photo_review_reason') }}: {{ $photo->review_reason }}</p>
                            @endif
                        </div>
                    @else
                        <label class="gallery-empty-slot" for="profile-photo-files" data-photo-slot-trigger data-photo-slot="{{ $slot }}" role="button" tabindex="0" aria-controls="profile-photo-files">
                            <x-profile-icon name="camera" />
                            <strong>{{ $slot === 0 ? __('profile_editor.photo_add_primary') : __('profile_editor.photo_add') }}</strong>
                            <span>{{ __('profile_editor.photo_file_rules') }}</span>
                        </label>
                    @endif
                    <img class="gallery-selected-photo" data-selected-photo alt="{{ __('profile_editor.photo_selected_alt') }}" width="400" height="400" hidden>
                    <div class="gallery-selection-status" data-selection-status hidden><x-profile-icon name="clock" /><span data-selection-copy data-ready-copy="{{ __('profile_editor.photo_ready') }}" data-cropped-copy="{{ __('profile_editor.photo_cropped_ready') }}">{{ __('profile_editor.photo_ready') }}</span></div>
                    <div class="gallery-selection-actions" data-photo-selection-actions hidden>
                        <x-button variant="outline-gold" size="xs" type="button" data-open-photo-crop><x-profile-icon name="crop" />{{ __('profile_editor.photo_crop') }}</x-button>
                        <x-button variant="gold" size="xs" type="submit" form="profile-photo-upload-form" data-loading-label="{{ __('profile_editor.photo_uploading') }}" data-loading-label-ur="{{ __('profile_editor.photo_uploading', [], 'ur') }}">{{ __('profile_editor.photo_upload') }}</x-button>
                        <x-button variant="ghost" size="xs" type="button" data-cancel-photo-selection>{{ __('profile_editor.photo_cancel') }}</x-button>
                    </div>
                </div>
            </article>
        @endfor
    </div>
    <p class="sr-only" id="photo-upload-help">{{ __('profile_editor.photo_upload_help') }}</p>
    <form id="profile-photo-upload-form" action="{{ route('profile.photos.store') }}" method="POST" enctype="multipart/form-data" class="sr-only profile-photo-upload-form" data-profile-photo-form>
        @csrf
        <input type="hidden" name="replace_photo" value="" data-replace-photo-id>
        <input type="hidden" data-photo-target-slot>
        <label class="sr-only" for="profile-photo-files">{{ __('profile_editor.photo_choose') }}</label>
        <input class="sr-only" id="profile-photo-files" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" required data-photo-files aria-describedby="photo-upload-help photo-client-error">
    </form>
    <p class="field-error photo-gallery-client-error" id="photo-client-error" data-photo-client-error role="alert" aria-live="assertive" hidden data-error-file="{{ __('profile_editor.photo_error_file') }}" data-error-dimensions="{{ __('profile_editor.photo_error_dimensions') }}" data-error-slot="{{ __('profile_editor.photo_error_slot') }}" data-error-open="{{ __('profile_editor.photo_error_open') }}"></p>
    <noscript>
        <form action="{{ route('profile.photos.store') }}" method="POST" enctype="multipart/form-data" class="profile-photo-noscript-upload">@csrf
            <label for="profile-photo-noscript-files">{{ __('profile_editor.photo_choose') }}</label>
            <input id="profile-photo-noscript-files" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" required>
            <x-button variant="gold" type="submit">{{ __('profile_editor.photo_upload') }}</x-button>
        </form>
    </noscript>
    <dialog class="profile-photo-crop-dialog" data-photo-crop aria-labelledby="photo-crop-title">
        <div class="profile-photo-crop-panel">
            <header><div><p>{{ __('profile_editor.photo_gallery') }}</p><h2 id="photo-crop-title">{{ __('profile_editor.photo_adjust') }}</h2></div><x-button variant="icon" size="sm" type="button" data-close-photo-crop :aria-label="__('profile_editor.photo_close_crop')"><span aria-hidden="true">×</span></x-button></header>
            <canvas width="400" height="400" aria-label="{{ __('profile_editor.photo_crop_preview') }}"></canvas>
            <div class="profile-photo-crop-controls">
                <label>{{ __('profile_editor.photo_crop_size') }}<input type="range" data-crop-size min="100" max="1000" value="1000"></label>
                <label>{{ __('profile_editor.photo_crop_horizontal') }}<input type="range" data-crop-x min="0" max="100" value="50"></label>
                <label>{{ __('profile_editor.photo_crop_vertical') }}<input type="range" data-crop-y min="0" max="100" value="50"></label>
            </div>
            <p class="profile-photo-crop-status" data-crop-status role="status" aria-live="polite" data-crop-error="{{ __('profile_editor.photo_crop_error') }}" data-crop-ready="{{ __('profile_editor.photo_crop_ready') }}"></p>
            <footer><x-button variant="secondary" size="sm" type="button" data-cancel-photo-crop>{{ __('profile_editor.photo_cancel') }}</x-button><x-button variant="gold" size="sm" type="button" data-apply-crop>{{ __('profile_editor.photo_use_crop') }}<x-profile-icon name="check" /></x-button></footer>
        </div>
    </dialog>
    <div class="profile-photo-privacy"><span>{{ __('profile_editor.photo_visibility') }}: <strong>{{ __('profile_editor.photo_visibility_values.'.($editorValues['privacy']['photo_visibility'] ?? 'hidden')) }}</strong></span><a href="{{ route('settings.edit', ['section' => 'privacy']) }}" aria-label="{{ __('profile_editor.photo_change_visibility') }}">{{ __('profile_editor.photo_visibility_change_short') }}</a></div>
@endcan

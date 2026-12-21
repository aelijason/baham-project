@extends('layouts.app')
@section('title', __('admin_photo_review.title').' — Baham')
@section('content')
<x-admin-shell :title="__('admin_photo_review.title')" :description="__('admin_photo_review.intro')">
    <div class="admin-photo-review-page" data-photo-review-page>
        <nav class="admin-photo-tabs" aria-label="{{ __('admin_photo_review.tabs_label') }}">
            @foreach(['pending', 'approved', 'rejected', 'all'] as $tab)
                <a href="{{ route('admin.photos.index', array_merge(request()->except(['page', 'photo']), ['status' => $tab])) }}" @if($status === $tab) aria-current="page" @endif>
                    <x-profile-icon :name="['pending' => 'clock', 'approved' => 'badge-check', 'rejected' => 'ban', 'all' => 'images'][$tab]" />
                    <span>{{ __('admin_photo_review.tabs.'.$tab) }}</span>
                    <span class="admin-photo-tab-count">{{ number_format($tab === 'all' ? $allPhotoCount : (int) ($counts[$tab] ?? 0)) }}</span>
                </a>
            @endforeach
        </nav>

        <div class="admin-photo-review-layout">
            <section class="admin-photo-queue" aria-label="{{ __('admin_photo_review.queue') }}">
                <form class="admin-photo-search" method="GET" action="{{ route('admin.photos.index') }}" data-photo-review-search>
                    <input type="hidden" name="status" value="{{ $status }}">
                    <label class="sr-only" for="admin-photo-search">{{ __('admin_photo_review.search') }}</label>
                    <input id="admin-photo-search" type="search" name="search" value="{{ $search }}" placeholder="{{ __('admin_photo_review.search_hint') }}" autocomplete="off">
                    <label class="sr-only" for="admin-photo-sort">{{ __('admin_photo_review.sort') }}</label>
                    <select id="admin-photo-sort" name="sort">
                        <option value="newest" @selected($sort === 'newest')>{{ __('admin_photo_review.newest') }}</option>
                        <option value="oldest" @selected($sort === 'oldest')>{{ __('admin_photo_review.oldest') }}</option>
                    </select>
                    <x-button variant="secondary" size="sm" type="submit">{{ __('admin_photo_review.search_action') }}</x-button>
                </form>

                <div class="admin-photo-queue-list" aria-live="polite" aria-busy="false">
                    @forelse($photos as $photo)
                        <a class="admin-photo-queue-item {{ $selected?->id === $photo->id ? 'is-selected' : '' }}" href="{{ route('admin.photos.index', array_merge(request()->except(['page', 'photo']), ['photo' => $photo->id])) }}" @if($selected?->id === $photo->id) aria-current="true" @endif>
                            <img src="{{ route('admin.photos.image', $photo->id) }}" alt="{{ __('admin_photo_review.photo_alt', ['name' => $photo->member_name]) }}" width="88" height="88" loading="lazy">
                            <span class="admin-photo-queue-copy">
                                <strong>{{ $photo->member_name ?: __('admin_photo_review.unnamed_member') }}</strong>
                                <span>{{ __('admin_photo_review.member_number', ['id' => $photo->user_id]) }}</span>
                                <time datetime="{{ $photo->created_at->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($photo->created_at) }}</time>
                                <span class="admin-photo-status is-{{ $photo->status }}"><x-profile-icon :name="['pending' => 'clock', 'approved' => 'badge-check', 'rejected' => 'ban', 'revoked' => 'ban'][$photo->status] ?? 'clock'" />{{ __('admin_photo_review.status.'.$photo->status) }}</span>
                            </span>
                            <x-profile-icon name="arrow-right" class="admin-photo-queue-arrow" />
                        </a>
                    @empty
                        <div class="admin-photo-empty" role="status"><x-profile-icon name="images" /><strong>{{ __('admin_photo_review.no_results') }}</strong><span>{{ __('admin_photo_review.no_results_help') }}</span></div>
                    @endforelse
                </div>
                @if($photos->hasPages())
                    <div class="admin-photo-pagination"><p>{{ __('admin_photo_review.showing', ['from' => $photos->firstItem(), 'to' => $photos->lastItem(), 'total' => $photos->total()]) }}</p>{{ $photos->links() }}</div>
                @elseif($photos->total() > 0)
                    <p class="admin-photo-pagination-summary">{{ __('admin_photo_review.showing', ['from' => $photos->firstItem(), 'to' => $photos->lastItem(), 'total' => $photos->total()]) }}</p>
                @endif
            </section>

            @if($selected)
                <section class="admin-photo-detail" aria-labelledby="admin-photo-member-name">
                    <header class="admin-photo-detail-heading">
                        <div><h2 id="admin-photo-member-name">{{ $selected->member_name ?: __('admin_photo_review.unnamed_member') }}</h2><p>{{ __('admin_photo_review.profile_id', ['id' => $memberProfileId ?? __('admin_photo_review.unavailable')]) }}</p><span class="admin-photo-status is-{{ $selected->status }}">{{ __('admin_photo_review.status.'.$selected->status) }}</span></div>
                        <a class="baham-button baham-button--secondary" href="{{ route('admin.member', $selected->user_id) }}">{{ __('admin_photo_review.view_profile') }}<x-profile-icon name="arrow-right" /></a>
                    </header>

                    <div class="admin-photo-detail-grid">
                        <div class="admin-photo-preview-column">
                            <div class="admin-photo-preview">
                                <img src="{{ route('admin.photos.image', $selected->id) }}" alt="{{ __('admin_photo_review.photo_alt', ['name' => $selected->member_name]) }}">
                                <button class="admin-photo-enlarge baham-interactive" type="button" data-photo-review-enlarge data-image-url="{{ route('admin.photos.image', $selected->id) }}" data-image-alt="{{ __('admin_photo_review.photo_alt', ['name' => $selected->member_name]) }}" aria-label="{{ __('admin_photo_review.enlarge') }}"><x-profile-icon name="eye" /></button>
                            </div>
                            <div class="admin-photo-thumbnails" aria-label="{{ __('admin_photo_review.member_photos') }}">
                                @foreach($memberPhotos as $memberPhoto)
                                    <a class="admin-photo-thumbnail {{ $memberPhoto->id === $selected->id ? 'is-selected' : '' }}" href="{{ route('admin.photos.index', array_merge(request()->except(['page', 'photo']), ['status' => 'all', 'photo' => $memberPhoto->id])) }}" aria-label="{{ __('admin_photo_review.select_photo', ['number' => $loop->iteration, 'status' => __('admin_photo_review.status.'.$memberPhoto->status)]) }}" @if($memberPhoto->id === $selected->id) aria-current="true" @endif>
                                        <img src="{{ route('admin.photos.image', $memberPhoto->id) }}" alt="" width="68" height="68" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        </div>

                        <div class="admin-photo-detail-side">
                            <section class="admin-photo-info-card" aria-labelledby="admin-photo-info-title">
                                <h3 id="admin-photo-info-title">{{ __('admin_photo_review.details') }}</h3>
                                <dl>
                                    <div><dt>{{ __('admin_photo_review.submitted') }}</dt><dd><time datetime="{{ $selected->created_at->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($selected->created_at) }}</time></dd></div>
                                    @if($selected->reviewed_at)<div><dt>{{ __('admin_photo_review.reviewed') }}</dt><dd><time datetime="{{ $selected->reviewed_at->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($selected->reviewed_at) }}</time></dd></div>@endif
                                    <div><dt>{{ __('admin_photo_review.file') }}</dt><dd>{{ $fileInfo['format'] ?? __('admin_photo_review.unavailable') }} · {{ $fileInfo ? number_format($fileInfo['size'] / 1024, 1).' KB' : __('admin_photo_review.unavailable') }}</dd></div>
                                    <div><dt>{{ __('admin_photo_review.dimensions') }}</dt><dd>{{ $fileInfo && $fileInfo['width'] && $fileInfo['height'] ? $fileInfo['width'].' × '.$fileInfo['height'] : __('admin_photo_review.unavailable') }}</dd></div>
                                    <div><dt>{{ __('admin_photo_review.total_photos') }}</dt><dd>{{ $memberPhotoCount }}</dd></div>
                                </dl>
                            </section>

                            <section class="admin-photo-info-card admin-photo-history" aria-labelledby="admin-photo-history-title">
                                <h3 id="admin-photo-history-title">{{ __('admin_photo_review.history') }}</h3>
                                <ol>
                                    @foreach($reviewHistory as $event)
                                        <li class="is-{{ $event->action }}">
                                            <span class="admin-photo-history-marker"><x-profile-icon :name="['approved' => 'badge-check', 'rejected' => 'ban', 'revoked' => 'ban', 'viewed' => 'eye'][$event->action] ?? 'clock'" /></span>
                                            <div><strong>{{ __('admin_photo_review.events.'.$event->action, ['name' => $event->actor_name ?: __('admin_photo_review.administrator')]) }}</strong><time datetime="{{ \Illuminate\Support\Carbon::parse($event->created_at)->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($event->created_at) }}</time>@if($event->private_notes)<p><b>{{ __('admin_photo_review.private_notes') }}:</b> {{ $event->private_notes }}</p>@endif</div>
                                        </li>
                                    @endforeach
                                    <li class="is-submitted"><span class="admin-photo-history-marker"><x-profile-icon name="user" /></span><div><strong>{{ __('admin_photo_review.events.submitted') }}</strong><time datetime="{{ $selected->created_at->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($selected->created_at) }}</time></div></li>
                                </ol>
                            </section>
                        </div>
                    </div>

                    @if($selected->status === 'pending')
                        <form class="admin-photo-decision" method="POST" action="{{ route('admin.photos.decide', array_merge(['id' => $selected->id], request()->only(['status', 'search', 'sort', 'page', 'photo']))) }}" data-photo-review-action-form data-photo-review-decision-form>
                            @csrf
                            <h3>{{ __('admin_photo_review.decision') }} <span aria-hidden="true">*</span></h3>
                            <div class="admin-photo-decision-options">
                                <label class="admin-photo-decision-option is-approve"><input type="radio" name="decision" value="approved" @checked(old('decision', 'approved') === 'approved') data-review-decision><span class="admin-photo-decision-icon"><x-profile-icon name="check" /></span><span><strong>{{ __('admin_photo_review.approve') }}</strong><small>{{ __('admin_photo_review.approve_help') }}</small></span></label>
                                <label class="admin-photo-decision-option is-reject"><input type="radio" name="decision" value="rejected" @checked(old('decision') === 'rejected') data-review-decision><span class="admin-photo-decision-icon"><x-profile-icon name="ban" /></span><span><strong>{{ __('admin_photo_review.reject') }}</strong><small>{{ __('admin_photo_review.reject_help') }}</small></span></label>
                            </div>
                            @error('decision')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            <div class="admin-photo-review-fields" data-rejection-fields hidden>
                                <label>{{ __('admin_photo_review.reason_member') }} <span aria-hidden="true">*</span>
                                    <select data-rejection-preset aria-label="{{ __('admin_photo_review.reason_preset') }}">
                                        <option value="">{{ __('admin_photo_review.reason_preset') }}</option>
                                        @foreach(['unclear', 'inappropriate', 'not_real', 'other'] as $reason)<option value="{{ $reason }}">{{ __('admin_photo_review.reasons.'.$reason) }}</option>@endforeach
                                    </select>
                                    <textarea name="reason" maxlength="1000" data-member-reason aria-describedby="admin-photo-reason-help">{{ old('reason') }}</textarea>
                                    <small id="admin-photo-reason-help">{{ __('admin_photo_review.reason_help') }}</small>
                                </label>
                                @error('reason')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <label class="admin-photo-notes-field">{{ __('admin_photo_review.private_notes') }}<textarea name="notes" maxlength="2000" placeholder="{{ __('admin_photo_review.notes_hint') }}">{{ old('notes', $privateNotes) }}</textarea></label>
                            @error('notes')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            <footer><x-button variant="emerald" type="submit" data-loading-label="{{ __('admin_photo_review.saving') }}">{{ __('admin_photo_review.save') }}<x-profile-icon name="check" /></x-button></footer>
                        </form>
                    @elseif($selected->status === 'approved')
                        <div class="admin-photo-state-banner is-approved"><x-profile-icon name="badge-check" /><div><strong>{{ __('admin_photo_review.approved_title') }}</strong><span>{{ __('admin_photo_review.approved_help') }}</span></div></div>
                        @if($privateNotes)<div class="admin-photo-private-note"><strong>{{ __('admin_photo_review.private_notes') }}</strong><p>{{ $privateNotes }}</p></div>@endif
                        <details class="admin-photo-revoke">
                            <summary class="baham-button baham-button--danger baham-interactive"><x-profile-icon name="ban" />{{ __('admin_photo_review.revoke') }}</summary>
                            <form method="POST" action="{{ route('admin.photos.decide', array_merge(['id' => $selected->id], request()->only(['status', 'search', 'sort', 'page', 'photo']))) }}" data-photo-review-action-form data-revoke-form>
                                @csrf<input type="hidden" name="decision" value="revoked">
                                <label>{{ __('admin_photo_review.reason_member') }} <span aria-hidden="true">*</span><textarea name="reason" required maxlength="1000">{{ old('reason') }}</textarea></label>
                                @error('reason')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                <label>{{ __('admin_photo_review.private_notes') }}<textarea name="notes" maxlength="2000">{{ old('notes', $privateNotes) }}</textarea></label>
                                <x-button variant="danger" type="submit" data-loading-label="{{ __('admin_photo_review.saving') }}">{{ __('admin_photo_review.confirm_revoke') }}</x-button>
                            </form>
                        </details>
                    @elseif($selected->status === 'rejected')
                        <div class="admin-photo-state-banner is-rejected"><x-profile-icon name="ban" /><div><strong>{{ __('admin_photo_review.rejected_title') }}</strong><span>{{ __('admin_photo_review.reason_member') }}: {{ $selected->review_reason ?: __('admin_photo_review.unavailable') }}</span></div></div>
                        @if($privateNotes)<div class="admin-photo-private-note"><strong>{{ __('admin_photo_review.private_notes') }}</strong><p>{{ $privateNotes }}</p></div>@endif
                    @else
                        <div class="admin-photo-state-banner is-revoked"><x-profile-icon name="ban" /><div><strong>{{ __('admin_photo_review.revoked_title') }}</strong><span>{{ __('admin_photo_review.reason_member') }}: {{ $selected->review_reason ?: __('admin_photo_review.unavailable') }}</span></div></div>
                        @if($privateNotes)<div class="admin-photo-private-note"><strong>{{ __('admin_photo_review.private_notes') }}</strong><p>{{ $privateNotes }}</p></div>@endif
                    @endif
                </section>
            @else
                <section class="admin-photo-detail admin-photo-detail-empty" role="status"><x-profile-icon name="images" /><h2>{{ __('admin_photo_review.select_prompt') }}</h2><p>{{ __('admin_photo_review.select_help') }}</p></section>
            @endif
        </div>
    </div>

    <dialog class="admin-photo-confirm-dialog" data-photo-review-confirm aria-labelledby="admin-photo-confirm-title" aria-describedby="admin-photo-confirm-description">
        <h2 id="admin-photo-confirm-title">{{ __('admin_photo_review.confirm_title') }}</h2><p id="admin-photo-confirm-description">{{ __('admin_photo_review.confirm_help') }}</p>
        <footer><x-button variant="secondary" type="button" data-photo-review-cancel>{{ __('admin_photo_review.cancel') }}</x-button><x-button variant="emerald" type="button" data-photo-review-confirm-action>{{ __('admin_photo_review.confirm') }}</x-button></footer>
    </dialog>
    <dialog class="admin-photo-zoom-dialog" data-photo-review-zoom aria-label="{{ __('admin_photo_review.enlarged_photo') }}">
        <button type="button" class="admin-photo-zoom-close baham-interactive" data-photo-review-zoom-close aria-label="{{ __('admin_photo_review.close') }}">×</button><img data-photo-review-zoom-image alt="">
    </dialog>
</x-admin-shell>
@endsection

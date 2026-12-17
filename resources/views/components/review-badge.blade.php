@props(['verification', 'verifiedAt'])
@php($badge = \App\Modules\Verification\ReviewBadge::key($verification, $verifiedAt))
@if($badge)
    <span class="identity-outcome-badge" title="{{ __('review_badge.'.$badge.'_help') }}">{{ __('review_badge.'.$badge) }}</span>
@endif

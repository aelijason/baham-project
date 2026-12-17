@props(['type' => 'success', 'title' => null, 'recipient' => null])
@php
    $types = ['success', 'error', 'warning', 'info'];
    $type = in_array($type, $types, true) ? $type : 'info';
    $icons = ['success' => '✓', 'error' => '×', 'warning' => '!', 'info' => 'i'];
    $titles = ['success' => __('alerts.saved_title'), 'error' => __('alerts.error_title'), 'warning' => __('alerts.warning_title'), 'info' => __('alerts.info_title')];
@endphp
<div class="baham-toast baham-toast-{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}" data-toast data-toast-type="{{ $type }}" @if($type === 'error') data-toast-persistent @endif>
    <span class="baham-alert-icon" aria-hidden="true">{{ $icons[$type] }}</span><div class="baham-alert-copy"><p class="baham-alert-title">{{ $title ?? $titles[$type] }}</p><div class="baham-alert-description">{{ $slot }}@if($recipient)<br><strong class="account-email" dir="ltr">{{ $recipient }}</strong>@endif</div></div>
    <button class="baham-alert-dismiss baham-interactive" type="button" data-toast-dismiss aria-label="{{ __('alerts.dismiss') }}">×</button><span class="baham-toast-progress" aria-hidden="true"></span>
</div>

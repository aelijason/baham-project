@props(['type' => 'info', 'title' => null, 'dismissible' => false])
@php
    $types = ['success', 'error', 'warning', 'info'];
    $type = in_array($type, $types, true) ? $type : 'info';
    $icons = ['success' => '✓', 'error' => '×', 'warning' => '!', 'info' => 'i'];
@endphp
<div {{ $attributes->class(['baham-alert', 'baham-alert-'.$type]) }} role="{{ $type === 'error' ? 'alert' : 'status' }}" @if($dismissible) data-dismissible-alert @endif>
    <span class="baham-alert-icon" aria-hidden="true">{{ $icons[$type] }}</span>
    <div class="baham-alert-copy">
        @if($title)<p class="baham-alert-title">{{ $title }}</p>@endif
        <div class="baham-alert-description">{{ $slot }}</div>
    </div>
    @if($dismissible)<button class="baham-alert-dismiss baham-interactive" type="button" data-alert-dismiss aria-label="{{ __('alerts.dismiss') }}">×</button>@endif
</div>

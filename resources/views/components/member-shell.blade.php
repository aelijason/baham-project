@props(['title', 'description' => null, 'showHeading' => true])
<div class="member-shell"><div class="member-content">
    @if($showHeading)<header class="member-heading"><p class="eyebrow">{{ __('member.baham_account') }}</p><h1>{{ $title }}</h1>@if($description)<p>{{ $description }}</p>@endif</header>@endif
    {{ $slot }}
</div></div>

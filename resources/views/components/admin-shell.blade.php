@props(['title', 'description' => null])
<div class="member-shell admin-shell"><div class="member-content">
    <header class="member-heading"><p class="eyebrow">{{ __('admin.administration') }}</p><h1>{{ $title }}</h1>@if($description)<p>{{ $description }}</p>@endif</header>
    {{ $slot }}
</div></div>

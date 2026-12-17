@props(['eyebrow' => 'Baham — Marriage Bureau', 'title', 'intro' => null])
<header class="page-heading">
    <p class="eyebrow">{{ $eyebrow }}</p>
    <h1>{{ $title }}</h1>
    @if($intro)<p class="lead">{{ $intro }}</p>@endif
</header>

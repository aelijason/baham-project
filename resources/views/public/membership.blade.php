@extends('layouts.app')
@section('title', 'Membership — Baham')
@section('content')
<x-page-heading eyebrow="Explore at your own pace" title="Room for your search." intro="A preview of digital membership options, designed for different ways of exploring." />
<x-service-preview />
<div class="plans-grid">
@foreach([
    ['Free', 'A place to begin.', ['Planned basic discovery and likes', 'Genuine profile-view counts']],
    ['Basic', 'A little more clarity.', ['Planned permitted visitor identities', 'Visibility remains subject to privacy controls']],
    ['Standard', 'Explore with more detail.', ['Planned incoming likes and advanced filters', 'Includes the planned Basic features']],
    ['Premium', 'More support for discovery.', ['Planned boost and priority recommendations', 'Anonymous browsing, subject to privacy rules']],
] as [$name, $tagline, $features])
<article class="plan"><p class="eyebrow">{{ $name }}</p><h2>{{ $tagline }}</h2><p class="plan-price">Pricing to be confirmed</p><ul>@foreach($features as $feature)<li>{{ $feature }}</li>@endforeach</ul><span class="plan-status">Not available for purchase</span></article>
@endforeach
</div>
<div class="prose"><h2>Membership respects your choices.</h2><p>A subscription alone will not unlock private photos or contact information. Anonymous visitors are not intended to become identifiable through paid access.</p><h2>Introductions are a separate step.</h2><p>Pay-per-match introductions are planned separately from digital memberships. Final pricing, payment deadlines and refund terms will be confirmed before any live charging.</p><a class="text-link" href="{{ route('how-it-works') }}">Understand the planned introduction process</a></div>
@endsection

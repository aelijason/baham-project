@extends('layouts.app')
@section('title', 'Personal matchmaking — Baham')
@section('content')
<x-page-heading eyebrow="A more personal approach" title="A thoughtful search, with support." intro="For people who prefer guidance from an approved matchmaker alongside their own choices." />
<x-service-preview />
<div class="editorial-split"><div class="feature-panel"><p class="eyebrow">The planned experience</p><h2>A person to guide.<br>A choice that stays yours.</h2><p>Our assisted model brings together an assigned matchmaker, suitable proposals, and your feedback. It is a service of introductions, not a guarantee of marriage.</p></div><ol class="process-list compact"><li><h2>Choose your support</h2><p>Review the package scope and terms before deciding whether to book.</p></li><li><h2>Work with an approved matchmaker</h2><p>Share preferences through the service and review proposals at your own pace.</p></li><li><h2>Decide what feels right</h2><p>Accept or decline a proposal. Candidate consent remains part of the introduction.</p></li></ol></div>
<div class="prose"><h2>Packages are being prepared.</h2><p>Basic, Standard and Premium assisted packages are planned. Prices, durations, proposal targets, extensions and refund terms will be confirmed before bookings open.</p><p>Introductions included in an assisted package are not intended to be charged again to the purchasing client. No packages are on sale yet.</p><a class="text-link" href="{{ route('faq') }}">Read common questions</a></div>
@endsection

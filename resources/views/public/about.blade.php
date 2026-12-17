@extends('layouts.app')
@section('title', 'About — Baham')
@section('content')
<x-page-heading eyebrow="Baham — Marriage Bureau" title="Built around a meaningful beginning." intro="A considered approach to marriage, starting with adults in Quetta, Pakistan." />
<div class="editorial-split"><div class="prose"><h2>A personal decision deserves care.</h2><p>Baham is being developed as a hybrid service: independent profile discovery alongside assisted matchmaking for people who prefer more guidance.</p><p>Our focus is on thoughtful introductions, adult participation and mutual choice. We do not promise a marriage or guaranteed compatibility.</p><h2>Starting locally.</h2><p>Quetta is our starting point. Registration and services are still in preparation; international expansion is not a current service.</p></div><div class="feature-panel"><p class="eyebrow">Our direction</p><h2>Thoughtful introductions.<br>Respectful choices.</h2><p>We’re preparing the safeguards, clear terms and support needed before welcoming members.</p><a class="text-link" href="{{ route('safety') }}">Explore our safety guidance</a></div></div>
@endsection

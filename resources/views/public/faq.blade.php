@extends('layouts.app')
@section('title', 'Common questions — Baham')
@section('content')
<x-page-heading eyebrow="A little clarity" title="Before you begin." intro="Answers about Baham, the planned service and what is available today." />
<x-faq-list />
<div class="page-callout"><h2>Looking for more information?</h2><p>Official contact channels will be published before launch.</p><a class="button" href="{{ route('contact') }}">Contact information</a></div>
@endsection

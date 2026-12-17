@extends('layouts.app')
@section('title', 'Contact — Baham')
@section('content')
<x-page-heading eyebrow="Stay in touch" title="We’re preparing to welcome you." intro="Official contact information will be published here before launch." />
<div class="editorial-split"><div class="feature-panel"><p class="eyebrow">Contact availability</p><h2>Our channels are being prepared.</h2><p>No public phone number, email address, office address or support hours have been confirmed yet.</p><p>Please check back for the official details.</p></div><div class="prose"><h2>Please keep your documents private.</h2><p>This page does not accept enquiries, identity documents or photographs. There is no contact form or message submission available yet.</p><p>Avoid sending payments or personal documents to anyone claiming to represent Baham before official channels are published.</p><a class="text-link" href="{{ route('faq') }}">Browse common questions</a></div></div>
@endsection

@extends('layouts.app')
@section('title', 'Terms — Baham')
@section('content')
<x-page-heading eyebrow="Service terms" title="Know what you’re choosing." intro="Service terms are being prepared and require approval before registration or purchases open." />
<div class="prose"><div class="preview-note"><p><strong>Terms are not final.</strong> This page is a status notice and does not present an approved service agreement.</p></div><h2>What still needs to be confirmed</h2><p>The final terms must cover service scope, adult participation, fees, consent, cancellations, refunds, assisted-service milestones, complaints and applicable legal requirements.</p><h2>No services are on sale</h2><p>Package descriptions are previews. Registration and purchases are not open, and no payment is requested through this site.</p><h2>No marriage guarantee</h2><p>Baham is being designed to support introductions. No claim of a guaranteed marriage or compatibility is made.</p><a class="text-link" href="{{ route('membership') }}">Explore the membership preview</a></div>
@endsection

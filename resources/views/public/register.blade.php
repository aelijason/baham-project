@extends('layouts.app')
@section('title', 'Registration information — Baham')
@section('content')
<x-page-heading eyebrow="A meaningful beginning" title="We look forward to welcoming you." intro="Registration is not open yet." />
<div class="availability"><h2>A little more preparation.</h2><p>We’re preparing the account experience, clear service terms and privacy safeguards before registration opens. No launch date has been announced.</p><p>This page does not collect names, email addresses, identity documents or payments.</p><div class="button-row"><a class="button" href="{{ route('how-it-works') }}">Discover how it works</a><a class="text-link" href="{{ route('membership') }}">Explore membership</a></div></div>
@endsection

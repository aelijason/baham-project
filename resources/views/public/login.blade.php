@extends('layouts.app')
@section('title', 'Log in — Baham')
@section('content')
<x-page-heading eyebrow="Welcome to Baham" title="Your next chapter is ahead." intro="Member login is not available yet." />
<div class="availability"><h2>We’re preparing account access.</h2><p>There is no login form to submit today. Please check back as we prepare to open registration.</p><a class="button" href="{{ route('how-it-works') }}">Explore how Baham will work</a></div>
@endsection

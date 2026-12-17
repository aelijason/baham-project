@extends('layouts.app')
@section('title', 'Page not found — Baham')
@section('content')
<x-page-heading eyebrow="Page not found" title="Let’s find your way back." intro="The page you’re looking for isn’t available." />
<a class="button" href="{{ route('home') }}">Return to home</a>
@endsection

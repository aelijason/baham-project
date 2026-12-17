@extends('layouts.app')

@section('title', 'Access unavailable — Baham')

@section('content')
    <section class="intro" aria-labelledby="access-heading">
        <p class="eyebrow">Access unavailable</p>
        <h1 id="access-heading">This page isn’t available to you.</h1>
        <p class="lead">You don’t have permission to open this workspace.</p>
        <a class="text-link" href="{{ route('home') }}">Return to home</a>
    </section>
@endsection

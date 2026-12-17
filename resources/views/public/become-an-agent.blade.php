@extends('layouts.app')
@section('title', 'Become a matchmaker — Baham')
@section('content')
<x-page-heading eyebrow="Personal matchmaking" title="Help someone begin a new chapter." intro="Our planned agent programme is for matchmakers who want to support thoughtful introductions." />
<div class="prose"><h2>Applications are not open yet.</h2><p>The planned programme requires verification and approval by Baham. Agent agreements, service milestones and payout terms must be approved before onboarding begins.</p><p>No application form, document collection or payout registration is available on this page.</p><a class="button" href="{{ route('personal-matchmaking') }}">Learn about the planned service</a></div>
@endsection

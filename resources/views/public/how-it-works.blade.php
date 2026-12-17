@extends('layouts.app')
@section('title', 'How it works — Baham')
@section('content')
<x-page-heading eyebrow="A thoughtful journey" title="One step at a time." intro="The planned path from introducing yourself to making a mutual choice." />
<x-service-preview />
<ol class="process-list">
<li><h2>Introduce yourself</h2><p>When registration opens, you’ll create an account, verify your email, confirm adult participation and complete your profile.</p></li>
<li><h2>Complete verification</h2><p>Verification will involve private document submission and manual review. Submissions are not open yet. Baham does not currently offer government verification or automated liveness checks.</p></li>
<li><h2>Explore and express interest</h2><p>The planned discovery experience will let eligible members explore profiles and send requests. Both people choose whether to continue.</p></li>
<li><h2>Agree on the next step</h2><p>A mutual match will not automatically reveal private contact details or photos. The planned paid-introduction process requires confirmed payments and explicit sharing consent.</p></li>
</ol>
<div class="page-callout"><h2>Prefer a little more guidance?</h2><p>Learn about our planned personal matchmaking service.</p><a class="button" href="{{ route('personal-matchmaking') }}">Explore personal matchmaking</a></div>
@endsection

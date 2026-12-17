@extends('layouts.app')
@section('title', 'Safety guidance — Baham')
@section('content')
<x-page-heading eyebrow="Move forward thoughtfully" title="Your comfort matters." intro="A few practical reminders while you explore the planned service." />
<div class="prose"><h2>Keep private information private.</h2><p>Do not send identity documents, private photographs, passwords or payment information through unconfirmed channels. Document collection is not open.</p><h2>Take your time.</h2><p>Be cautious about pressure to move quickly, share sensitive details or send money. An introduction does not guarantee someone’s intentions or compatibility.</p><h2>Let consent guide the next step.</h2><p>Baham’s planned process requires mutual interest and explicit consent before sharing private photos or contact details. Membership alone does not unlock them.</p><h2>Know what is available.</h2><p>Registration, verification uploads, reporting tools and payments are not open yet. We do not currently claim government verification or automated liveness checks.</p><a class="text-link" href="{{ route('privacy') }}">Privacy notice status</a></div>
@endsection

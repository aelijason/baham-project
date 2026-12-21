@extends('layouts.app')
@section('title', 'Verify administrator email — Baham')
@section('content')
<x-admin-shell title="Verify your new email address" description="Confirm the address requested for your administrator account.">
    <section class="member-card">
        @if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <p>The verification link works only for the administrator who requested it.</p>
        <form method="POST" action="{{ route('admin.email.verify') }}" data-admin-email-verification class="admin-account-form">@csrf
            <input type="hidden" name="token" value="">
            <p data-admin-email-link-error hidden>The verification link is missing or invalid. Request a new link from Account Settings.</p>
            <x-button type="submit" disabled>Verify email address</x-button>
        </form>
        <noscript>JavaScript is required to securely read the verification link.</noscript>
    </section>
</x-admin-shell>
@endsection

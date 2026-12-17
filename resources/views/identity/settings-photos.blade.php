@extends('layouts.app')
@section('title', __('Identity Verification').' — Baham')
@section('content')
<x-member-shell :title="__('Identity Verification')" :description="__('Submit a request for your identity badge.')" :show-heading="false">
    <section class="member-card member-form-card identity-verification-card" aria-label="{{ __('Identity Verification') }}">
        @include('profiles.verification')
    </section>
</x-member-shell>
@endsection

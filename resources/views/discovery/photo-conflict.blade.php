@extends('layouts.app')
@section('title', __('search_profiles.photo_requests').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.photo_requests')" :show-heading="false">
    <div class="profile-search-page"><section class="profile-search-empty" role="alert">
        <h1>{{ __('search_profiles.photo_requests') }}</h1>
        <p>{{ __('search_profiles.photo_request_conflict') }}</p>
        <a class="button" href="{{ route('discovery.photo-requests') }}">{{ __('search_profiles.photo_requests') }}</a>
    </section></div>
</x-member-shell>
@endsection

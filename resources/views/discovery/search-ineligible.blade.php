@extends('layouts.app')
@section('title', __('search_profiles.title').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.title')" :show-heading="false">
    <div class="profile-search-page"><section class="profile-search-empty" role="alert">
        <h1>{{ __('search_profiles.access_title') }}</h1>
        <p>{{ __('search_profiles.access_help') }}</p>
        <a class="button" href="{{ route('profile.edit') }}">{{ __('search_profiles.access_profile') }}</a>
    </section></div>
</x-member-shell>
@endsection

@extends('layouts.app')
@section('title', __('search_profiles.view_photos').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.view_photos')" :show-heading="false">
    <div class="profile-search-page"><a href="{{ route('discovery.search.profile', $profileId) }}">← {{ __('search_profiles.view_profile') }}</a><h1>{{ __('search_profiles.view_photos') }}</h1><div class="profile-search-results">@foreach($photos as $photo)<img class="profile-search-authorized-photo" src="{{ route('discovery.photos.image', ['profileId' => $profileId, 'photo' => $photo]) }}" alt="{{ __('search_profiles.authorized_photo') }}">@endforeach</div></div>
</x-member-shell>
@endsection

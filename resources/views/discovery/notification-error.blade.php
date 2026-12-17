@extends('layouts.app')
@section('title', __('search_profiles.interaction_notifications').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.interaction_notifications')" :show-heading="false">
    <div class="profile-search-page"><section class="profile-search-empty" role="alert">
        <h1>{{ __('search_profiles.notification_error') }}</h1>
        <p>{{ __('search_profiles.interaction_retry') }}</p>
        <a class="button" href="{{ route('discovery.interaction-notifications', $cursor ? ['cursor' => $cursor] : []) }}">{{ __('search_profiles.retry') }}</a>
    </section></div>
</x-member-shell>
@endsection

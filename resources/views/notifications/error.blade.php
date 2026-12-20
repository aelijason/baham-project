@extends('layouts.app')
@section('title', __('notifications.title').' — Baham')
@section('content')
<x-member-shell :title="__('notifications.title')">
    <div class="settings-empty"><x-profile-icon name="bell" /><h1>{{ __('notifications.load_failed') }}</h1><x-button variant="secondary" :href="route('member.notifications', $filters)">{{ __('notifications.retry') }}</x-button></div>
</x-member-shell>
@endsection

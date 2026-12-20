@extends('layouts.app')
@section('title', __('notifications.unavailable').' — Baham')
@section('content')
<x-member-shell :title="__('notifications.title')">
    <div class="settings-empty"><x-profile-icon name="bell" /><p role="status">{{ __('notifications.unavailable') }}</p><x-button variant="secondary" :href="route('member.notifications', $filters)">{{ __('notifications.back') }}</x-button></div>
</x-member-shell>
@endsection

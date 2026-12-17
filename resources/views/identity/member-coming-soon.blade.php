@extends('layouts.app')
@section('title', __('member_navigation.'.$moduleKey).' — Baham')
@section('content')
<div class="member-shell"><div class="member-content">
    <header class="member-heading"><h1>{{ __('member_navigation.'.$moduleKey) }}</h1></header>
    <section class="member-card">
        <x-profile-icon :name="$moduleIcon" />
        <h2>{{ __('member_navigation.coming_soon') }}</h2>
        <p>{{ __('member_navigation.descriptions.'.$moduleKey) }}</p>
        <a class="button" href="{{ route('member.home') }}">{{ __('member_navigation.back') }}</a>
    </section>
</div></div>
@endsection

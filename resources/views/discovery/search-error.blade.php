@extends('layouts.app')
@section('title', __('search_profiles.title').' — Baham')
@section('content')
<x-member-shell :title="__('search_profiles.title')" :show-heading="false"><div class="profile-search-page"><section class="profile-search-empty" role="alert"><h1>{{ __('search_profiles.error_title') }}</h1><p>{{ __('search_profiles.error_help') }}</p><a class="button" href="{{ $retry }}">{{ __('search_profiles.retry') }}</a><a href="{{ route('discovery.search') }}">{{ __('search_profiles.reset') }}</a></section></div></x-member-shell>
@endsection

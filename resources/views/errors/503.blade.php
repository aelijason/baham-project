@extends('layouts.app')
@section('title', __('identity.closed').' — Baham')
@section('content')
<x-page-heading :title="__('identity.closed')" />
<a class="button" href="{{ route('home') }}">{{ __('identity.back_home') }}</a>
@endsection

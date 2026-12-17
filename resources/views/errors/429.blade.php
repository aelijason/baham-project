@extends('layouts.app')
@section('title', __('identity.too_many').' — Baham')
@section('content')
<x-page-heading :title="__('identity.too_many')" />
<a class="button" href="{{ route('home') }}">{{ __('identity.back_home') }}</a>
@endsection

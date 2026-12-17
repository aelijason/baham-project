@extends('layouts.app')
@section('title', __('profile.edit').' — Baham')
@section('content')
<div class="member-shell profile-workspace"><div class="member-content">
@include('profiles.wizard')
</div></div>
@endsection

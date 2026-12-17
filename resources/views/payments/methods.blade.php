@extends('layouts.app')
@section('title', ($admin ? __('payments.admin_title') : __('payments.member_title')).' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('payments.preview') }}</p>
    <h1>{{ $admin ? __('payments.admin_title') : __('payments.member_title') }}</h1>
    <p>{{ __('payments.notice') }}</p>
    @if($errors->any()) <div role="alert">{{ __('payments.error') }}</div> @endif
    @if($admin)
        @foreach($methods as $method => $enabled)
            <div class="availability">
                <h2>{{ __('payments.'.$method) }}</h2>
                <p>{{ $enabled ? __('payments.enabled') : __('payments.disabled') }}</p>
                <form method="POST" action="{{ route('payments.preview.update') }}">
                    @csrf
                    <input type="hidden" name="method" value="{{ $method }}">
                    <input type="hidden" name="enabled" value="{{ $enabled ? '0' : '1' }}">
                    <button class="button baham-interactive" type="submit">{{ $enabled ? __('payments.disable') : __('payments.enable') }} {{ __('payments.'.$method) }}</button>
                </form>
            </div>
        @endforeach
    @else
        @forelse(array_keys(array_filter($methods)) as $method)
            <div class="availability"><h2>{{ __('payments.'.$method) }}</h2></div>
        @empty
            <p>{{ __('payments.empty') }}</p>
        @endforelse
    @endif
</section>
@endsection

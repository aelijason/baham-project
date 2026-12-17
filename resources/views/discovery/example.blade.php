@extends('layouts.app')
@section('title', __('discovery.example_title').' — Baham')
@section('content')
<section class="discovery-preview">
    <p class="eyebrow">{{ __('discovery.notice') }}</p>
    <h1>{{ $profile->display_name }}</h1>
    <p>{{ __('discovery.age') }}: {{ $profile->age }}</p>
    <p>{{ __('discovery.like_notice') }}</p>
    @if($liked)
        <p role="status">{{ __('discovery.liked') }}</p>
    @else
        <form method="POST" action="{{ route('discovery.example.like', $profile->id) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('discovery.like') }}</button></form>
    @endif
    <div class="availability">
        <h2>{{ __('discovery.request_title') }}</h2>
        <p>{{ __('discovery.request_notice') }}</p>
        @if(!$requestStatus)
            <form method="POST" action="{{ route('discovery.example.request', $profile->id) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('discovery.request_send') }}</button></form>
        @else
            <p role="status">{{ __('discovery.request_status') }}: {{ __('discovery.request_'.$requestStatus) }}</p>
            @if($requestStatus === 'accepted')
                @if($matchId)<p><a class="button" href="{{ route('discovery.consent', $matchId) }}">{{ __('consent.title') }}</a></p>@endif
                @if($matchId)<p><a class="button" href="{{ route('bank-preview.member', $matchId) }}">{{ __('bank_preview.member_title') }}</a></p>@endif
                @if($matchId && auth()->user()->can('access-synthetic-conversation', $matchId))
                    <a class="button" href="{{ route('discovery.conversation', $matchId) }}">{{ __('discovery.chat_open') }}</a>
                @else
                    <p>{{ __('discovery.chat_locked') }}</p>
                @endif
            @endif
            @if($requestStatus === 'pending')
                <p>{{ __('discovery.request_expires') }}: {{ \Illuminate\Support\Carbon::parse($matchRequest->expires_at)->toDateString() }}</p>
                <form method="POST" action="{{ route('discovery.example.decision', $profile->id) }}">@csrf
                    <button class="button baham-interactive" type="submit" name="decision" value="accepted">{{ __('discovery.simulate_accept') }}</button>
                    <button class="button baham-interactive" type="submit" name="decision" value="declined">{{ __('discovery.simulate_decline') }}</button>
                    <button class="button baham-interactive" type="submit" name="decision" value="cancelled">{{ __('discovery.request_cancel') }}</button>
                </form>
            @endif
        @endif
    </div>
    <div class="availability">
        <h2>{{ __('discovery.test_safety') }}</h2>
        <p>{{ __('discovery.safety_notice') }}</p>
        <form method="POST" action="{{ route('discovery.example.block', $profile->id) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('discovery.block') }}</button></form>
        <form method="POST" action="{{ route('discovery.example.report', $profile->id) }}" class="account-form">@csrf
            <div class="form-field"><label for="test-reason">{{ __('discovery.report_reason') }}</label><select id="test-reason" name="reason" required><option value="test_safety">{{ __('discovery.reason_safety') }}</option><option value="test_other">{{ __('discovery.reason_other') }}</option></select></div>
            <button class="button baham-interactive" type="submit">{{ __('discovery.report') }}</button>
        </form>
    </div>
    <p><a class="text-link" href="{{ route('discovery.preview') }}">{{ __('discovery.back_examples') }}</a></p>
</section>
@endsection

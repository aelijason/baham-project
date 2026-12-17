@extends('layouts.app')
@section('title', __('assisted_preview.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('assisted_preview.preview') }}</p>
    <h1>{{ __('assisted_preview.title') }}</h1>
    <p>{{ __('assisted_preview.notice') }}</p>
    <p><a class="button" href="{{ route('assisted-preview.proposals') }}">{{ __('assisted_preview.proposals_title') }}</a></p>
    <p><a class="button" href="{{ route('assisted-preview.progress') }}">{{ __('assisted_preview.progress_title') }}</a></p>
    @if($errors->any())<div role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <h2>{{ __('assisted_preview.agents') }}</h2>
    @foreach(['agent_a', 'agent_b'] as $agent)
        @php($approved = (bool) ($agents->get($agent)->approved ?? false))
        <div class="availability"><h3>{{ __('assisted_preview.'.$agent) }}</h3><p>{{ $approved ? __('assisted_preview.approved') : __('assisted_preview.not_approved') }}</p>
            <form method="POST" action="{{ route('assisted-preview.approval') }}">@csrf
                <input type="hidden" name="agent" value="{{ $agent }}"><input type="hidden" name="approved" value="{{ $approved ? '0' : '1' }}">
                <button class="button baham-interactive" type="submit">{{ $approved ? __('assisted_preview.revoke') : __('assisted_preview.approve') }} — {{ __('assisted_preview.'.$agent) }}</button>
            </form>
        </div>
    @endforeach
    <h2>{{ __('assisted_preview.assignments') }}</h2>
    @foreach(['client_a', 'client_b'] as $client)
        @php($assignment = $assignments->get($client))
        <div class="availability"><h3>{{ __('assisted_preview.'.$client) }}</h3>
            @if($assignment)
                <p>{{ __('assisted_preview.assigned') }}: {{ __('assisted_preview.'.$assignment->agent_fixture) }} / {{ __('assisted_preview.'.$assignment->package_fixture) }}</p>
                @if(!($agents->get($assignment->agent_fixture)->approved ?? false))<p>{{ __('assisted_preview.revoked_notice') }}</p>@endif
            @else<p>{{ __('assisted_preview.unassigned') }}</p>@endif
            <form method="POST" action="{{ route('assisted-preview.assign') }}" class="account-form">@csrf
                <input type="hidden" name="client" value="{{ $client }}">
                <div class="form-field"><label for="agent-{{ $client }}">{{ __('assisted_preview.choose_agent') }}</label><select id="agent-{{ $client }}" name="agent"><option value="agent_a">{{ __('assisted_preview.agent_a') }}</option><option value="agent_b">{{ __('assisted_preview.agent_b') }}</option></select></div>
                <div class="form-field"><label for="package-{{ $client }}">{{ __('assisted_preview.choose_package') }}</label><select id="package-{{ $client }}" name="package"><option value="package_a">{{ __('assisted_preview.package_a') }}</option><option value="package_b">{{ __('assisted_preview.package_b') }}</option></select></div>
                <button class="button baham-interactive" type="submit">{{ __('assisted_preview.assign') }} — {{ __('assisted_preview.'.$client) }}</button>
            </form>
        </div>
    @endforeach
</section>
@endsection

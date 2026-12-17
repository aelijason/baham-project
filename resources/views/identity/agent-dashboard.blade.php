@extends('layouts.app')
@section('title', __('navigation.agent_title').' — Baham')
@section('content')
<div class="member-shell agent-shell"><div class="member-content">
    <header class="member-heading"><p class="eyebrow">Baham</p><h1>{{ __('navigation.agent_title') }}</h1><p>{{ __('navigation.agent_intro') }}</p></header>
    <section class="member-card" id="agent-account"><x-registration-icon name="person" /><h2>{{ __('navigation.agent_account') }}</h2><dl class="member-details"><div><dt>{{ __('identity.email') }}</dt><dd dir="ltr">{{ auth()->user()->email }}</dd></div><div><dt>{{ __('member.email_verified') }}</dt><dd>{{ auth()->user()->email_verified_at->format('d M Y') }}</dd></div><div><dt>{{ __('navigation.registered') }}</dt><dd>{{ auth()->user()->created_at->format('d M Y') }}</dd></div></dl></section>
    <section class="member-card member-privacy-card" id="agent-services"><x-registration-icon name="shield-lock" /><div><h2>{{ __('navigation.agent_services') }}</h2><p>{{ __('navigation.agent_unavailable') }}</p><p>{{ __('navigation.agent_explanation') }}</p></div></section>
</div></div>
@endsection

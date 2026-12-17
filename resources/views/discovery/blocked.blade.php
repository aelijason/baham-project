@extends('layouts.app')
@section('title', __('discovery.blocked').' — Baham')
@section('content')
<section class="discovery-preview">
    <p class="eyebrow">{{ __('discovery.notice') }}</p><h1>{{ __('discovery.blocked') }}</h1>
    @forelse($blocks as $block)
        <div class="availability"><h2>{{ $block->display_name }}</h2><form method="POST" action="{{ route('discovery.example.unblock', $block->id) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('discovery.unblock') }}</button></form></div>
    @empty
        <p>{{ __('discovery.no_blocks') }}</p>
    @endforelse
    <p><a class="text-link" href="{{ route('discovery.preview') }}">{{ __('discovery.back_examples') }}</a></p>
</section>
@endsection

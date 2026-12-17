@extends('layouts.app')
@section('title', __('discovery.notifications').' — Baham')
@section('content')
<section class="discovery-preview">
    <p class="eyebrow">{{ __('discovery.notice') }}</p><h1>{{ __('discovery.notifications') }}</h1>
    <p>{{ __('discovery.notifications_notice') }}</p>
    @forelse($events as $event)
        <div class="availability"><p>{{ __('discovery.notification_'.$event->event) }}</p><time datetime="{{ \Illuminate\Support\Carbon::parse($event->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($event->created_at)->toDateString() }}</time>
            @if($event->read_at)
                <p>{{ __('discovery.read') }}</p>
            @else
                <form method="POST" action="{{ route('discovery.notifications.read', $event->id) }}">@csrf<button class="button baham-interactive" type="submit">{{ __('discovery.mark_read') }}</button></form>
            @endif
        </div>
    @empty
        <p>{{ __('discovery.no_notifications') }}</p>
    @endforelse
    @if($events->hasPages())
        <nav class="discovery-pages" aria-label="{{ __('discovery.notifications') }}">
            @if($events->previousPageUrl())<a href="{{ $events->previousPageUrl() }}">{{ __('discovery.previous') }}</a>@endif
            <span>{{ __('discovery.page', ['current' => $events->currentPage(), 'last' => $events->lastPage()]) }}</span>
            @if($events->nextPageUrl())<a href="{{ $events->nextPageUrl() }}">{{ __('discovery.next') }}</a>@endif
        </nav>
    @endif
    <p><a class="text-link" href="{{ route('discovery.preview') }}">{{ __('discovery.back_examples') }}</a></p>
</section>
@endsection

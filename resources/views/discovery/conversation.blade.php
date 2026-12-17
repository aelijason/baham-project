@extends('layouts.app')
@section('title', __('discovery.chat_title').' — Baham')
@section('content')
<section class="discovery-preview" data-synthetic-chat data-poll-url="{{ route('discovery.conversation.poll', $match) }}">
    <p class="eyebrow">{{ __('discovery.notice') }}</p><h1>{{ __('discovery.chat_title') }}</h1>
    <p>{{ __('discovery.chat_notice') }}</p>
    <ul data-chat-messages aria-live="polite">@foreach($messages as $message)<li>{{ $message->body }}</li>@endforeach</ul>
    <p data-chat-error role="status" hidden>{{ __('discovery.chat_stopped') }}</p>
    <form method="POST" action="{{ route('discovery.conversation.send', $match) }}" class="account-form">@csrf
        <div class="form-field"><label for="test-message">{{ __('discovery.chat_message') }}</label><textarea id="test-message" name="body" maxlength="1000" required>{{ old('body') }}</textarea></div>
        <button class="button baham-interactive" type="submit">{{ __('discovery.chat_send') }}</button>
    </form>
    <p><a class="text-link" href="{{ route('discovery.preview') }}">{{ __('discovery.back_examples') }}</a></p>
</section>
@endsection

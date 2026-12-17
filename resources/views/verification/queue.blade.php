@extends('layouts.app')
@section('title', __('synthetic.queue').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <h1>{{ __('synthetic.queue') }}</h1><p>{{ __('synthetic.review_notice') }}</p>
    @forelse($records as $record)
        <div class="notice"><h2>{{ __('synthetic.item') }} #{{ $record->id }}</h2>
            <p>{{ $record->method ? __('synthetic.'.$record->method) : __('synthetic.legacy') }}</p>
            @foreach($positions->get($record->id, collect()) as $image)
                <figure><img src="{{ route('synthetic.images.view', ['record' => $record, 'position' => $image->position]) }}" alt="{{ __('synthetic.'.$image->position) }}" width="320" height="200"><figcaption>{{ __('synthetic.'.$image->position) }}</figcaption></figure>
            @endforeach
            <form method="POST" action="{{ route('synthetic.review', $record) }}" class="account-form">
                @csrf
                <button class="button baham-interactive" type="submit" name="decision" value="approved">{{ __('synthetic.approve') }}</button>
                <button class="button baham-interactive" type="submit" name="decision" value="rejected">{{ __('synthetic.reject') }}</button>
            </form>
        </div>
    @empty
        <p>{{ __('synthetic.empty') }}</p>
    @endforelse
    {{ $records->links() }}
</section>
@endsection

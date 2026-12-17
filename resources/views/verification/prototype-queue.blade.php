@extends('layouts.app')
@section('title', __('image_prototype.queue').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <h1>{{ __('image_prototype.queue') }}</h1><p>{{ __('image_prototype.queue_notice') }}</p>
    @forelse($records as $record)
        <div class="notice"><h2>{{ __('image_prototype.request') }} #{{ $record->id }}</h2><p>{{ __('image_prototype.'.$record->method) }}</p>
            @foreach($files->get($record->id, collect()) as $file)
                <figure><img src="{{ route('image-prototype.image', ['id' => $record->id, 'position' => $file->position]) }}" alt="{{ __('image_prototype.'.$file->position) }}" width="320"><figcaption>{{ __('image_prototype.'.$file->position) }}</figcaption></figure>
            @endforeach
            <form method="POST" action="{{ route('image-prototype.review', ['id' => $record->id]) }}" class="account-form">@csrf
                <button type="submit" name="decision" value="approved" class="button baham-interactive">{{ __('image_prototype.approve') }}</button>
                <button type="submit" name="decision" value="rejected" class="button baham-interactive">{{ __('image_prototype.reject') }}</button>
            </form>
        </div>
    @empty <p>{{ __('image_prototype.no_records') }}</p> @endforelse
    {{ $records->links() }}
</section>
@endsection

@extends('layouts.app')
@section('title', __('image_prototype.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <h1>{{ __('image_prototype.title') }}</h1><div class="notice">{{ __('image_prototype.warning') }}</div>
    @if($record && $record->status !== 'removed')
        <p>{{ __('image_prototype.'.$record->status) }}</p>
        <form method="POST" action="{{ route('image-prototype.remove') }}" class="account-form">@csrf @method('DELETE')
            <button type="submit" class="button baham-interactive">{{ __('image_prototype.remove') }}</button>
        </form>
    @else
        <p>{{ __('image_prototype.instruction') }}</p><a href="{{ route('image-prototype.sample') }}">{{ __('image_prototype.download') }}</a>
        @foreach(['face' => ['front', 'left', 'right'], 'cnic' => ['front', 'back']] as $method => $positions)
            <form method="POST" action="{{ route('image-prototype.submit') }}" enctype="multipart/form-data" class="account-form">
                @csrf <h2>{{ __('image_prototype.'.$method) }}</h2><input type="hidden" name="method" value="{{ $method }}">
                @foreach($positions as $position)
                    <div class="form-field"><label for="{{ $method }}-{{ $position }}">{{ __('image_prototype.'.$position) }}</label>
                        <input id="{{ $method }}-{{ $position }}" type="file" name="{{ $position }}" accept="image/jpeg,image/png" @if($method === 'face' && app()->environment('testing')) capture="user" @endif required aria-describedby="{{ $method }}-{{ $position }}-error" @error($position) aria-invalid="true" @enderror>
                        <p id="{{ $method }}-{{ $position }}-error" class="field-error">@error($position){{ $message }}@enderror</p>
                    </div>
                @endforeach
                <label><input type="checkbox" name="test_acknowledgement" value="1" required> {{ __('image_prototype.ack') }}</label>
                <button type="submit" class="button baham-interactive">{{ __('image_prototype.submit') }}</button>
            </form>
        @endforeach
    @endif
</section>
@endsection

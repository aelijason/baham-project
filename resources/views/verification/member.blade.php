@extends('layouts.app')
@section('title', __('synthetic.title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('synthetic.notice') }}</p>
    <h1>{{ __('synthetic.title') }}</h1>
    <div class="notice" role="status"><strong>{{ __('synthetic.status') }}: {{ __('synthetic.'.($record?->status ?? 'none')) }}</strong></div>
    @if($record && $record->status === 'pending')
        <form method="POST" action="{{ route('synthetic.restart') }}" class="account-form">@csrf
            <p>{{ __('synthetic.restart_help') }}</p><button type="submit" class="button baham-interactive">{{ __('synthetic.restart') }}</button>
        </form>
    @endif
    @if($record && $record->status === 'pending' && $record->method && !$hasImages)
        <form method="POST" action="{{ route('synthetic.images.generate') }}" class="account-form">@csrf
            <p>{{ __('synthetic.generate_help') }}</p><button type="submit" class="button baham-interactive">{{ __('synthetic.generate') }}</button>
        </form>
    @elseif($hasImages)
        <p>{{ __('synthetic.generated') }}</p>
        @if(in_array($record->status, ['rejected', 'cancelled']))
            <form method="POST" action="{{ route('synthetic.images.remove') }}" class="account-form">@csrf @method('DELETE')
                <button type="submit" class="button baham-interactive">{{ __('synthetic.remove') }}</button>
            </form>
        @endif
    @endif
    @if(!$record || (in_array($record->status, ['rejected', 'cancelled']) && !$hasImages))
        <p>{{ __('synthetic.instructions') }}</p>
        <a class="text-link" href="{{ route('synthetic.fixture') }}">{{ __('synthetic.download') }}</a>
        @foreach(['face' => ['front', 'left', 'right'], 'cnic' => ['front', 'back']] as $method => $fields)
            <form method="POST" action="{{ route('synthetic.submit') }}" enctype="multipart/form-data" class="account-form" data-account-form>
                @csrf
                <h2>{{ __('synthetic.'.$method) }}</h2>
                <input type="hidden" name="method" value="{{ $method }}">
                @foreach($fields as $field)
                    <div class="form-field"><label for="{{ $method }}-{{ $field }}">{{ __('synthetic.'.$field) }}</label>
                        <input type="file" id="{{ $method }}-{{ $field }}" name="{{ $field }}" accept=".txt,text/plain" required aria-describedby="{{ $method }}-{{ $field }}-error" @error($field) aria-invalid="true" @enderror>
                        <p id="{{ $method }}-{{ $field }}-error" class="field-error">@error($field){{ $message }}@enderror</p>
                    </div>
                @endforeach
                <button type="submit" class="button baham-interactive">{{ __('synthetic.submit') }}</button>
            </form>
        @endforeach
    @endif
</section>
@endsection

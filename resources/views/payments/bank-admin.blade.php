@extends('layouts.app')
@section('title', __('bank_preview.admin_title').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('bank_preview.preview') }}</p>
    <h1>{{ __('bank_preview.admin_title') }}</h1><p>{{ __('bank_preview.notice') }}</p>
    @if($errors->any())<p role="alert">{{ __('bank_preview.invalid') }}</p>@endif
    @forelse($orders as $order)
        <div class="availability">
            <p>{{ __('bank_preview.reference') }}: <strong>{{ $order->reference }}</strong></p>
            <p>{{ __('bank_preview.fixture_values') }}</p>
            <form method="POST" action="{{ route('bank-preview.review') }}" class="account-form">@csrf
                <input type="hidden" name="reference" value="{{ $order->reference }}">
                <div class="form-field"><label>{{ __('bank_preview.amount') }} <input type="number" name="amount" min="1" max="1000000000" required></label></div>
                <input type="hidden" name="currency" value="TST">
                <button class="button baham-interactive" type="submit">{{ __('bank_preview.compare') }}</button>
            </form>
        </div>
    @empty <p>{{ __('bank_preview.empty') }}</p> @endforelse
    {{ $orders->links() }}
</section>
@endsection

@extends('layouts.app')
@section('title', __('admin_overview.'.$section).' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <p class="eyebrow">{{ __('admin_overview.preview') }}</p>
    <h1>{{ __('admin_overview.'.$section) }}</h1>
    <p>{{ __('admin_overview.notice') }}</p>
    <p><a href="{{ route('admin.home') }}">{{ __('admin_overview.back') }}</a></p>
    @forelse($records as $record)
        <div class="availability">
            @if($section === 'accounts')
                <p>{{ __('admin_overview.account') }} #{{ $record->id }} · {{ $record->role }} · {{ $record->email_verified_at ? __('admin_overview.email_verified') : __('admin_overview.email_unverified') }}</p>
            @else
                <p>{{ __('admin_overview.report') }} #{{ $record->id }} · {{ __('admin_overview.fixture') }} #{{ $record->fixture_id }} · {{ __('admin_overview.'.$record->reason) }}</p>
                <p>{{ $record->created_at }}</p>
                @if($record->reviewed_at)
                    <p>{{ __('admin_overview.reviewed') }}</p>
                @else
                    <form method="POST" action="{{ route('admin-overview.review', $record->id) }}">@csrf
                        <button class="button baham-interactive" type="submit">{{ __('admin_overview.review') }}</button>
                    </form>
                @endif
            @endif
        </div>
    @empty <p>{{ __('admin_overview.empty') }}</p> @endforelse
    {{ $records->links() }}
</section>
@endsection

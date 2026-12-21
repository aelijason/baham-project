@extends('layouts.app')
@section('title', __('search_profiles.report_queue').' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <h1>{{ __('search_profiles.report_queue') }}</h1><p>{{ __('search_profiles.notice') }}</p>
    <a href="{{ route('admin.home') }}">{{ __('admin_overview.back') }}</a>
    <form method="get" action="{{ route('discovery.admin-reports') }}"><label>{{ __('search_profiles.report_reference') }}<input type="number" name="reference" min="1" value="{{ request('reference') }}"></label><label>{{ __('search_profiles.report_status') }}<select name="status"><option value="">{{ __('search_profiles.any') }}</option>@foreach(['pending', 'under_review', 'resolved', 'dismissed'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ __('search_profiles.report_'.$status) }}</option>@endforeach</select></label><button class="baham-button baham-button--emerald baham-interactive" type="submit">{{ __('search_profiles.search') }}</button></form>
    @forelse($reports as $report)<article class="availability"><h2><a href="{{ route('discovery.admin-reports.show', $report->id) }}">{{ __('search_profiles.report_reference') }} #{{ $report->id }}</a></h2><p>{{ __('search_profiles.reason_'.$report->reason) }} · {{ __('search_profiles.report_'.$report->status) }} · {{ \App\Modules\Identity\Support\AdminDate::format($report->created_at) }}</p></article>@empty<p>{{ __('search_profiles.report_empty') }}</p>@endforelse
    {{ $reports->links() }}
</section>
@endsection

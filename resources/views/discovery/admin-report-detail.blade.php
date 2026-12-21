@extends('layouts.app')
@section('title', __('search_profiles.report_reference').' #'.$report->id.' — Baham')
@section('content')
<section class="auth-panel profile-page">
    <a href="{{ route('discovery.admin-reports') }}">{{ __('search_profiles.report_queue') }}</a>
    <h1>{{ __('search_profiles.report_reference') }} #{{ $report->id }}</h1><p>{{ __('search_profiles.reason_'.$report->reason) }} · {{ __('search_profiles.report_'.$report->status) }} · {{ \App\Modules\Identity\Support\AdminDate::format($report->created_at) }}</p>
    <p>{{ __('search_profiles.report_target') }} #{{ $report->target_id }}</p>
    @if($report->description)<p>{{ $report->description }}</p>@endif
    @if($errors->any())<div role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @unless(in_array($report->status, ['resolved', 'dismissed']))<form method="post" action="{{ route('discovery.admin-reports.update', $report->id) }}">@csrf<label>{{ __('search_profiles.report_note') }}<textarea name="note" maxlength="1000">{{ old('note') }}</textarea></label><label>{{ __('search_profiles.report_update') }}<select name="action" required>@if($report->status === 'pending')<option value="under_review">{{ __('search_profiles.report_under_review') }}</option>@else<option value="resolved">{{ __('search_profiles.report_resolved') }}</option><option value="dismissed">{{ __('search_profiles.report_dismissed') }}</option>@endif<option value="note">{{ __('search_profiles.report_note_action') }}</option></select></label><button class="button baham-interactive" type="submit">{{ __('search_profiles.report_update') }}</button></form>@endunless
    <h2>{{ __('search_profiles.report_history') }}</h2>@foreach($events as $event)<article class="availability"><p>{{ $event->action }} · {{ \App\Modules\Identity\Support\AdminDate::format($event->created_at) }} · #{{ $event->actor_id }}</p>@if($event->note)<p>{{ $event->note }}</p>@endif</article>@endforeach
</section>
@endsection

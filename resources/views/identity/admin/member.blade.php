@extends('layouts.app')
@section('title', __('admin.member').' #'.$account->id.' — Baham')
@section('content')
<x-admin-shell :title="__('admin.member').' #'.$account->id" :description="__('admin.member_intro')">
    <a class="text-link" href="{{ route('admin.members') }}">← {{ __('admin.back_members') }}</a>
    <section class="member-card"><h2>{{ __('member.account_details') }}</h2><dl class="admin-details"><div><dt>{{ __('identity.email') }}</dt><dd dir="ltr">{{ $account->email }}</dd></div><div><dt>{{ __('admin.email_status') }}</dt><dd>{{ $account->email_verified_at ? __('admin.verified') : __('admin.pending') }}</dd></div><div><dt>{{ __('admin.registered') }}</dt><dd>{{ \App\Modules\Identity\Support\AdminDate::format($account->created_at, false) }}</dd></div><div><dt>{{ __('admin.profile_status') }}</dt><dd>{{ $profile?->completed_at ? __('profile.complete') : __('member.draft') }}</dd></div></dl></section>
    <section class="member-card"><h2>{{ __('admin.profile_details') }}</h2><dl class="admin-details">@foreach(['display_name', 'gender', 'country', 'city', 'marital_status', 'education', 'occupation', 'languages'] as $field)<div><dt>{{ __('profile.'.$field) }}</dt><dd>{{ $profile?->{$field} ?: __('member.not_added') }}</dd></div>@endforeach</dl><p class="admin-muted">{{ $profile?->visible ? __('member.future_visibility') : __('member.visibility_private') }}</p></section>
    <section class="member-card"><h2>{{ __('profile.preferences') }}</h2><dl class="admin-details">@foreach(['age_min', 'age_max', 'gender', 'locations', 'education', 'marital_status', 'languages'] as $field)<div><dt>{{ __('profile.'.(in_array($field, ['age_min', 'age_max']) ? $field : 'preferred_'.$field)) }}</dt><dd>{{ $preference?->{$field} ?: __('member.not_added') }}</dd></div>@endforeach</dl></section>
    <section class="member-card" id="deletion"><h2>{{ __('admin.deletions') }}</h2><p>{{ $deletion ? __('admin.request_recorded') : __('admin.no_request') }}</p>@if($deletion)<p class="admin-muted">{{ \App\Modules\Identity\Support\AdminDate::format($deletion->requested_at) }}</p>@endif</section>
    <div class="notice">{{ __('admin.approval_help') }}</div>
</x-admin-shell>
@endsection

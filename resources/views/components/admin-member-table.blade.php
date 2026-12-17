@props(['members'])
<div class="admin-table-wrap" tabindex="0" role="region" aria-label="{{ __('admin.members') }}">
<table class="admin-table"><thead><tr><th scope="col">{{ __('admin.member') }}</th><th scope="col">{{ __('admin.email_status') }}</th><th scope="col">{{ __('admin.profile_status') }}</th><th scope="col">{{ __('admin.registered') }}</th></tr></thead><tbody>
@forelse($members as $member)
<tr><td><a href="{{ route('admin.member', $member->id) }}">{{ $member->display_name ?: __('admin.unnamed') }}</a><span class="admin-email" dir="ltr">{{ $member->email }}</span>@if(str_ends_with(strtolower($member->email), '@example.test'))<small class="admin-muted">{{ __('admin.test_account') }}</small>@endif</td><td><span class="admin-badge {{ $member->email_verified_at ? 'is-verified' : '' }}">{{ $member->email_verified_at ? __('admin.verified') : __('admin.pending') }}</span></td><td>{{ $member->completed_at ? __('profile.complete') : __('member.draft') }}</td><td><time datetime="{{ \Carbon\CarbonImmutable::parse($member->created_at)->toIso8601String() }}">{{ \Carbon\CarbonImmutable::parse($member->created_at)->format('d M Y') }}</time></td></tr>
@empty<tr><td colspan="4" class="admin-empty">{{ __('admin.no_members') }}</td></tr>@endforelse
</tbody></table></div>

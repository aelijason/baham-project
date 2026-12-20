@extends('layouts.app')
@section('title', __('notifications.title').' — Baham')
@section('content')
<x-member-shell :title="__('notifications.title')" :show-heading="false">
<div class="member-notifications">
    <header class="settings-screen-heading"><span class="settings-heading-icon"><x-profile-icon name="bell" /></span><div><p class="eyebrow">{{ __('member.baham_account') }}</p><h1>{{ __('notifications.title') }}</h1><p>{{ __('notifications.description') }}</p></div><x-button variant="secondary" :href="route('settings.edit', ['section' => 'notifications'])">{{ __('notifications.preferences') }}</x-button></header>
    <div class="member-notification-stats" aria-label="{{ __('notifications.title') }}">
        @foreach(['total', 'unread', 'required', 'recent'] as $key)<div class="member-card"><strong data-notification-stat="{{ $key }}">{{ $stats[$key] }}</strong><span>{{ __('notifications.'.$key) }}</span></div>@endforeach
    </div>
    <nav class="settings-tabbar member-notification-tabs" aria-label="{{ __('notifications.title') }}">
        @foreach(['all', 'unread', 'interactions', 'membership', 'account', 'archived'] as $name)
            <a href="{{ route('member.notifications', array_merge(collect($filters)->except('tab')->all(), ['tab' => $name])) }}" @if($tab === $name) aria-current="page" @endif>{{ __('notifications.'.$name) }} @if(array_key_exists($name, $stats))<span data-notification-tab-count="{{ $name }}">({{ $stats[$name] }})</span>@endif</a>
        @endforeach
    </nav>
    <form class="member-notification-filters settings-panel" method="GET" action="{{ route('member.notifications') }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label>{{ __('notifications.search') }}<input name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
        <label>{{ __('notifications.category') }}<select name="category"><option value="">{{ __('notifications.all') }}</option>@foreach(['interactions', 'membership', 'account'] as $category)<option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ __('notifications.'.$category) }}</option>@endforeach</select></label>
        <label>{{ __('notifications.status') }}<select name="status">@foreach(['all', 'unread', 'read', 'action_required', 'action_completed'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? 'all') === $status)>{{ __('notifications.'.$status) }}</option>@endforeach</select></label>
        <label>{{ __('notifications.date') }}<select name="date">@foreach(['all' => 'all_time', 'today' => 'today', '7days' => 'last_7', '30days' => 'last_30', 'custom' => 'custom'] as $date => $label)<option value="{{ $date }}" @selected(($filters['date'] ?? 'all') === $date)>{{ __('notifications.'.$label) }}</option>@endforeach</select></label>
        <label>{{ __('notifications.from') }}<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label>{{ __('notifications.to') }}<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <label>{{ __('notifications.sort') }}<select name="sort"><option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>{{ __('notifications.newest') }}</option><option value="oldest" @selected(($filters['sort'] ?? 'newest') === 'oldest')>{{ __('notifications.oldest') }}</option></select></label>
        <label>{{ __('notifications.page_size') }}<select name="per_page">@foreach([10, 20, 50] as $size)<option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 20) === $size)>{{ $size }}</option>@endforeach</select></label>
        <div class="member-notification-filter-actions"><x-button type="submit" size="sm">{{ __('notifications.filter') }}</x-button><x-button variant="secondary" size="sm" :href="route('member.notifications')">{{ __('notifications.reset') }}</x-button></div>
    </form>
    <div class="member-notification-toolbar">
        <p>{{ __('notifications.results', ['count' => $items->total()]) }}</p>
        <form id="notification-bulk" method="POST" action="{{ route('member.notifications.bulk', $filters) }}">@csrf
            <label><input type="checkbox" data-notification-select-all> {{ __('notifications.select_page') }}</label>
            <span data-notification-selected>{{ __('notifications.selected', ['count' => 0]) }}</span>
            <label class="sr-only" for="notification-bulk-action">{{ __('notifications.apply') }}</label><select id="notification-bulk-action" name="action"><option value="read">{{ __('notifications.mark_read') }}</option><option value="unread">{{ __('notifications.mark_unread') }}</option>@if($tab === 'archived')<option value="restore">{{ __('notifications.restore') }}</option>@else<option value="archive">{{ __('notifications.archive') }}</option>@endif</select>
            <x-button type="submit" size="sm" data-notification-apply>{{ __('notifications.apply') }}</x-button>
        </form>
        @if($stats['unread'] > 0)<form method="POST" action="{{ route('member.notifications.bulk', $filters) }}">@csrf<input type="hidden" name="action" value="read_all"><x-button variant="secondary" size="sm" type="submit">{{ __('notifications.mark_all_read') }}</x-button></form>@endif
    </div>
    <p class="member-notification-refresh" role="status" data-notification-list-refresh hidden>{{ __('notifications.list_changed') }} <a href="{{ request()->fullUrl() }}">{{ __('notifications.refresh_list') }}</a></p>
    @php
        $lastGroup = null;
    @endphp
    <div class="member-notification-list">
        @forelse($items as $item)
            @php
                $date = \Illuminate\Support\Carbon::parse($item->created_at);
                $group = $date->isToday() ? 'today' : ($date->isYesterday() ? 'yesterday' : ($date->greaterThanOrEqualTo(now()->startOfWeek()) ? 'this_week' : 'earlier'));
                $state = app(\App\Modules\Notifications\NotificationCatalog::class)->actionState($item);
            @endphp
            @if($group !== $lastGroup)
                <h2 class="member-notification-date">{{ __('notifications.'.$group) }}</h2>
                @php $lastGroup = $group; @endphp
            @endif
            <article @class(['member-notification-row', 'is-unread' => $item->read_at === null])>
                <input type="checkbox" name="ids[]" value="{{ $item->id }}" form="notification-bulk" aria-label="{{ __('notifications.select') }}: {{ __('notifications.events.'.$item->event.'.title') }}" data-notification-select>
                <span class="member-notification-icon" aria-hidden="true"><x-profile-icon :name="str_starts_with($item->event, 'photo_') ? 'images' : (str_starts_with($item->event, 'identity_') ? 'shield-check' : (str_starts_with($item->event, 'interest_') ? 'heart' : 'bell'))" /></span>
                <div><div class="member-notification-row-heading"><h3><a href="{{ route('member.notifications.show', array_merge(['id' => $item->id], $filters)) }}">{{ __('notifications.events.'.$item->event.'.title') }}</a></h3>@unless($item->read_at)<span class="settings-badge">{{ __('notifications.unread') }}</span>@endunless @if($item->priority === 'high')<span class="settings-badge">{{ __('notifications.important') }}</span>@endif</div><p>{{ __('notifications.events.'.$item->event.'.body') }}</p><small>{{ __('notifications.'.$item->category) }} · <time datetime="{{ $date->toIso8601String() }}" title="{{ $date->translatedFormat('d M Y, H:i') }}">{{ $date->diffForHumans() }}</time> @if($state === 'action_required')· {{ __('notifications.action_required') }}@endif</small></div>
                <div class="member-notification-row-actions"><x-button variant="secondary" size="xs" :href="route('member.notifications.show', array_merge(['id' => $item->id], $filters))">{{ __('notifications.details') }}</x-button><form method="POST" action="{{ route('member.notifications.update', array_merge(['id' => $item->id], $filters)) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="{{ $item->archived_at ? 'restore' : 'archive' }}"><x-button variant="ghost" size="xs" type="submit">{{ $item->archived_at ? __('notifications.restore') : __('notifications.archive') }}</x-button></form></div>
            </article>
        @empty
            <div class="settings-empty"><x-profile-icon name="bell" /><h2>{{ $tab === 'unread' ? __('notifications.empty_unread') : ($tab === 'archived' ? __('notifications.empty_archived') : ($filters ? __('notifications.empty_filtered') : __('notifications.empty'))) }}</h2>@if($filters)<x-button variant="secondary" :href="route('member.notifications')">{{ __('notifications.reset') }}</x-button>@endif</div>
        @endforelse
    </div>
    {{ $items->links() }}
</div>
</x-member-shell>
@endsection

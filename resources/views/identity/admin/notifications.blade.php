@extends('layouts.app')
@section('title', 'Notifications — Baham')
@section('content')
<x-admin-shell title="Notifications" description="Review security and account activity for your administrator account.">
    @if(session('status'))<div class="admin-settings-feedback" role="status">{{ session('status') }}</div>@endif
    <section class="member-card" aria-labelledby="admin-notifications-heading">
        <div class="admin-notifications-heading"><h2 id="admin-notifications-heading">Recent notifications</h2>
            @if($notifications->count())<form method="POST" action="{{ route('admin.notifications.read-all') }}">@csrf<x-button type="submit" variant="secondary">Mark all as read</x-button></form>@endif
        </div>
        <p>{{ $total }} total · {{ $unread }} unread</p>
        <form method="GET" action="{{ route('admin.notifications') }}" class="admin-notifications-filters">
            <label for="notification-status">Status</label><select id="notification-status" name="status"><option value="all">All</option><option value="unread" @selected(($filters['status'] ?? '') === 'unread')>Unread</option></select>
            <label for="notification-category">Category</label><select id="notification-category" name="category"><option value="all">All categories</option><option value="security" @selected(($filters['category'] ?? '') === 'security')>Security</option><option value="activity" @selected(($filters['category'] ?? '') === 'activity')>Account activity</option></select>
            <x-button type="submit" variant="secondary" size="sm">Apply</x-button>
        </form>
        <ul class="admin-notifications-list">
            @forelse($notifications as $notification)
                @if($loop->first || \App\Modules\Identity\Support\AdminDate::format($notification->created_at, false) !== \App\Modules\Identity\Support\AdminDate::format($notifications[$loop->index - 1]->created_at, false))
                    <li class="admin-notification-date"><strong>{{ \App\Modules\Identity\Support\AdminDate::format($notification->created_at, false) }}</strong></li>
                @endif
                <li @if(!$notification->read_at) class="is-unread" @endif>
                    <div><strong>{{ $notification->data['title'] ?? 'Security notification' }}</strong>
                        @if(!$notification->read_at)<span class="admin-notification-unread">Unread</span>@endif
                        <p>{{ $notification->data['description'] ?? '' }}</p>
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ \App\Modules\Identity\Support\AdminDate::format($notification->created_at) }}</time>
                        @if(isset($deliveries[$notification->id]))<p class="admin-muted">Email: {{ match($deliveries[$notification->id]->mail_status) { 'sent' => 'Sent to transport', 'failed' => 'Delivery needs attention', 'disabled' => 'Disabled for optional activity', 'external' => 'Handled by email change', default => ucfirst($deliveries[$notification->id]->mail_status) } }}</p>@endif
                    </div>
                    <div class="admin-notification-actions">
                        @if(($notification->data['destination'] ?? '') === 'admin.settings.security')<x-button :href="route('admin.settings.security')" variant="secondary" size="sm">Security settings</x-button>@endif
                        @if(!$notification->read_at)<form method="POST" action="{{ route('admin.notifications.read', $notification->id) }}">@csrf<x-button type="submit" variant="ghost" size="sm">Mark as read</x-button></form>@endif
                        @if($notification->read_at)<form method="POST" action="{{ route('admin.notifications.unread', $notification->id) }}">@csrf<x-button type="submit" variant="ghost" size="sm">Mark as unread</x-button></form>@endif
                        @if(isset($deliveries[$notification->id]) && $deliveries[$notification->id]->mail_status === 'failed' && $deliveries[$notification->id]->failure_kind === 'configuration')<form method="POST" action="{{ route('admin.notifications.retry', $notification->id) }}">@csrf<x-button type="submit" variant="secondary" size="sm">Retry email</x-button></form>@endif
                    </div>
                </li>
            @empty
                <li><p>No notifications match these filters.</p></li>
            @endforelse
        </ul>
        {{ $notifications->links() }}
    </section>
</x-admin-shell>
@endsection

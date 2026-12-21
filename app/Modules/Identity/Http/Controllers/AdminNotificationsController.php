<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Notifications\AdminSecurityNotice;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdminNotificationsController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $filters = $request->validate(['status' => ['nullable', Rule::in(['all', 'unread'])], 'category' => ['nullable', Rule::in(['all', 'security', 'activity'])]]);
        $base = $request->user()->notifications()->where('type', AdminSecurityNotice::class);
        $total = (clone $base)->count();
        $unread = (clone $base)->whereNull('read_at')->count();
        if (($filters['status'] ?? 'all') === 'unread') {
            $base->whereNull('read_at');
        }
        if (($filters['category'] ?? 'all') === 'activity') {
            $base->whereIn('data->event', ['photo_updated', 'photo_removed']);
        } elseif (($filters['category'] ?? 'all') === 'security') {
            $base->whereNotIn('data->event', ['photo_updated', 'photo_removed']);
        }
        $perPage = DB::table('admin_display_preferences')->where('user_id', $request->user()->id)->value('activity_per_page') ?? 20;
        $notifications = $base->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $deliveries = DB::table('admin_security_deliveries')->whereIn('notification_id', $notifications->pluck('id'))->get()->keyBy('notification_id');

        return response()->view('identity.admin.notifications', compact('notifications', 'deliveries', 'filters', 'total', 'unread'))->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, string $id)
    {
        Gate::authorize('access-admin-workspace');
        $notification = $request->user()->notifications()->where('type', AdminSecurityNotice::class)->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return to_route('admin.notifications')->with('status', 'Notification marked as read.');
    }

    public function readAll(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $request->user()->unreadNotifications()->where('type', AdminSecurityNotice::class)->update(['read_at' => now()]);

        return to_route('admin.notifications')->with('status', 'Notifications marked as read.');
    }

    public function unread(Request $request, string $id)
    {
        Gate::authorize('access-admin-workspace');
        $notification = $request->user()->notifications()->where('type', AdminSecurityNotice::class)->whereKey($id)->firstOrFail();
        $notification->markAsUnread();

        return to_route('admin.notifications')->with('status', 'Notification marked as unread.');
    }

    public function retry(Request $request, string $id)
    {
        Gate::authorize('access-admin-workspace');
        $request->user()->notifications()->where('type', AdminSecurityNotice::class)->whereKey($id)->firstOrFail();
        DB::transaction(function () use ($request, $id): void {
            $changed = DB::table('admin_security_deliveries')->where('notification_id', $id)->where('mail_status', 'failed')->where('failure_kind', 'configuration')->whereNotNull('recipient')
                ->update(['mail_status' => 'pending', 'failure_kind' => null, 'cycle_attempt_count' => 0, 'updated_at' => now()]);
            abort_unless($changed, 409, 'This delivery cannot safely be retried.');
            DB::table('admin_access_events')->insert(['actor_id' => $request->user()->id, 'action' => 'admin_delivery_retry', 'occurred_at' => now()]);
            DB::afterCommit(fn () => app(AdminSecurityNotifications::class)->enqueue($id));
        });

        return to_route('admin.notifications')->with('status', 'Delivery queued for retry.');
    }

    public function preferences(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $data = $request->validate(['photo_activity_email' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $query = DB::table('admin_display_preferences')->where('user_id', $user->id);
            if ($query->exists()) {
                $query->update(['photo_activity_email' => $data['photo_activity_email'], 'updated_at' => now()]);
            } else {
                DB::table('admin_display_preferences')->insert(['user_id' => $user->id, 'photo_activity_email' => $data['photo_activity_email'], 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('admin_access_events')->insert(['actor_id' => $user->id, 'action' => 'notification_prefs_updated', 'occurred_at' => now()]);
        });

        return to_route('admin.settings.notifications')->with('status', 'Notification preferences saved.');
    }
}

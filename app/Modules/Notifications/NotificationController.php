<?php

namespace App\Modules\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

final class NotificationController extends Controller
{
    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['all', 'unread', 'interactions', 'membership', 'account', 'archived'])],
            'category' => ['nullable', Rule::in(['interactions', 'membership', 'account'])],
            'status' => ['nullable', Rule::in(['all', 'read', 'unread', 'action_required', 'action_completed'])],
            'date' => ['nullable', Rule::in(['all', 'today', '7days', '30days', 'custom'])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_if:date,custom'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_if:date,custom', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'per_page' => ['nullable', Rule::in(['10', '20', '50'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        if (($filters['date'] ?? null) !== 'custom') {
            unset($filters['from'], $filters['to']);
        }

        return $filters;
    }

    public function index(Request $request, NotificationQuery $notifications)
    {
        $filters = $this->filters($request);
        $user = $request->user();
        try {
            $base = $notifications->for($user);
            $stats = $notifications->counts($base);
            $tab = $filters['tab'] ?? 'all';
            $query = clone $base;
            $tab === 'archived' ? $query->whereNotNull('n.archived_at') : $query->whereNull('n.archived_at');
            if ($tab === 'unread') {
                $query->whereNull('n.read_at');
            } elseif (in_array($tab, ['interactions', 'membership', 'account'], true)) {
                $query->where('n.category', $tab);
            }
            if (isset($filters['category'])) {
                $query->where('n.category', $filters['category']);
            }
            match ($filters['status'] ?? 'all') {
                'read' => $query->whereNotNull('n.read_at'),
                'unread' => $query->whereNull('n.read_at'),
                'action_required' => $notifications->actionRequired($query),
                'action_completed' => $notifications->actionCompleted($query),
                default => null,
            };
            $date = $filters['date'] ?? 'all';
            $start = match ($date) {
                'today' => now()->startOfDay(), '7days' => now()->subDays(7), '30days' => now()->subDays(30),
                'custom' => Carbon::parse($filters['from'], config('app.timezone'))->startOfDay(), default => null,
            };
            if ($start) {
                $query->where('n.created_at', '>=', $start);
            }
            if ($date === 'custom') {
                $query->where('n.created_at', '<=', Carbon::parse($filters['to'], config('app.timezone'))->endOfDay());
            }
            if (filled($filters['q'] ?? null)) {
                $needle = mb_strtolower(trim($filters['q']));
                $events = collect(array_keys(NotificationCatalog::EVENTS))->filter(function (string $event) use ($needle): bool {
                    foreach (['en', 'ur'] as $locale) {
                        foreach (['title', 'body'] as $field) {
                            if (str_contains(mb_strtolower((string) trans('notifications.events.'.$event.'.'.$field, [], $locale)), $needle)) {
                                return true;
                            }
                        }
                    }

                    return false;
                })->all();
                $query->whereIn('n.event', $events);
            }
            $query->orderBy('n.created_at', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->orderBy('n.id', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc');
            $items = $query->select('n.*')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();
            $items->setCollection($items->getCollection()->filter(fn ($item) => app(NotificationCatalog::class)->visible($user, $item))->values());

            return response()->view('notifications.index', compact('items', 'stats', 'filters', 'tab'))->header('Cache-Control', 'private, no-store');
        } catch (QueryException $exception) {
            Log::warning('Member notification inbox could not be loaded.', ['exception' => get_class($exception)]);

            return response()->view('notifications.error', compact('filters'), 503)->header('Cache-Control', 'private, no-store');
        }
    }

    public function show(Request $request, string $id, NotificationCatalog $catalog)
    {
        $filters = $this->filters($request);
        $item = DB::table('member_notifications')->where('recipient_id', $request->user()->id)->whereNull('dismissed_at')->where('id', $id)->first();
        abort_unless($item, 404);
        if (! $catalog->visible($request->user(), $item)) {
            return response()->view('notifications.unavailable', ['filters' => $filters])->header('Cache-Control', 'private, no-store');
        }
        DB::table('member_notifications')->where('id', $id)->where('recipient_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
        $item->read_at ??= now();

        return response()->view('notifications.show', ['item' => $item, 'destination' => $catalog->destination($request->user(), $item), 'filters' => $filters])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $id, NotificationCatalog $catalog)
    {
        $filters = $this->filters($request);
        $action = $request->validate(['action' => ['required', Rule::in(['read', 'unread', 'archive', 'restore'])]])['action'];
        $item = DB::table('member_notifications')->where('recipient_id', $request->user()->id)->whereNull('dismissed_at')->where('id', $id)->first();
        abort_unless($item && $catalog->visible($request->user(), $item), 404);
        $column = in_array($action, ['read', 'unread'], true) ? 'read_at' : 'archived_at';
        DB::table('member_notifications')->where('id', $id)->where('recipient_id', $request->user()->id)->update([$column => in_array($action, ['read', 'archive'], true) ? now() : null, 'updated_at' => now()]);

        return to_route('member.notifications', $filters)->with('toast', __('notifications.updated'));
    }

    public function bulk(Request $request, NotificationQuery $notifications, NotificationCatalog $catalog)
    {
        $filters = $this->filters($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['read', 'unread', 'archive', 'restore', 'read_all'])],
            'ids' => ['required_unless:action,read_all', 'array', 'max:50'],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ]);
        $query = $notifications->for($request->user());
        if ($data['action'] === 'read_all') {
            $count = 0;
            foreach ((clone $query)->whereNull('n.archived_at')->whereNull('n.read_at')->orderBy('n.id')->cursor() as $item) {
                if ($catalog->visible($request->user(), $item)) {
                    $count += DB::table('member_notifications')->where('recipient_id', $request->user()->id)->where('id', $item->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
                }
            }
        } else {
            $rows = (clone $query)->whereIn('n.id', $data['ids'])->get(['n.*']);
            abort_unless($rows->count() === count($data['ids']), 404);
            foreach ($rows as $item) {
                abort_unless($catalog->visible($request->user(), $item), 404);
                abort_unless($data['action'] === 'restore' ? $item->archived_at !== null : $item->archived_at === null, 409);
            }
            $column = in_array($data['action'], ['read', 'unread'], true) ? 'read_at' : 'archived_at';
            $count = DB::table('member_notifications')->where('recipient_id', $request->user()->id)->whereIn('id', $data['ids'])->update([$column => in_array($data['action'], ['read', 'archive'], true) ? now() : null, 'updated_at' => now()]);
        }

        return to_route('member.notifications', $filters)->with('toast', __('notifications.bulk_updated', ['count' => $count]));
    }

    public function feed(Request $request, NotificationQuery $notifications)
    {
        try {
            $base = $notifications->for($request->user());
            $counts = $notifications->counts($base);
            $query = (clone $base)->whereNull('n.archived_at');
            $recent = (clone $query)->orderByDesc('n.created_at')->limit(5)->get(['n.*'])->filter(fn ($item) => app(NotificationCatalog::class)->visible($request->user(), $item))->map(fn ($item) => [
                'id' => $item->id,
                'title' => __('notifications.events.'.$item->event.'.title'),
                'body' => __('notifications.events.'.$item->event.'.body'),
                'time' => Carbon::parse($item->created_at)->diffForHumans(),
                'unread' => $item->read_at === null,
                'url' => route('member.notifications.show', $item->id),
            ])->values();

            return response()->json(['unread' => $counts['unread'], 'counts' => $counts, 'recent' => $recent])->header('Cache-Control', 'private, no-store');
        } catch (QueryException $exception) {
            Log::warning('Member notification feed could not be loaded.', ['exception' => get_class($exception)]);

            return response()->json(['message' => __('notifications.refresh_failed')], 503)->header('Cache-Control', 'private, no-store');
        }
    }
}

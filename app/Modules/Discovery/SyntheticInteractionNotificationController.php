<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class SyntheticInteractionNotificationController extends Controller
{
    public function index(Request $request, SyntheticInteractionNotifications $notifications)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        $input = $request->validate(['cursor' => ['nullable', 'string', 'max:512']]);
        $before = null;
        if (filled($input['cursor'] ?? null)) {
            try {
                $decoded = Crypt::decryptString($input['cursor']);
                if (! preg_match('/^[1-9][0-9]{0,18}$/D', $decoded) || (float) $decoded > PHP_INT_MAX) {
                    throw new \UnexpectedValueException;
                }
                $before = (int) $decoded;
            } catch (\Throwable) {
                throw ValidationException::withMessages(['cursor' => __('search_profiles.notification_invalid_page')]);
            }
        }
        try {
            $rows = collect();
            $visibility = [];
            do {
                $query = DB::table('member_interaction_notifications')->where('recipient_id', $request->user()->id)
                    ->whereNotExists(function ($query): void {
                        $query->selectRaw('1')->from('member_blocks')->where(function ($pair): void {
                            $pair->where(function ($direction): void {
                                $direction->whereColumn('member_blocks.blocker_id', 'member_interaction_notifications.recipient_id')->whereColumn('member_blocks.blocked_id', 'member_interaction_notifications.actor_id');
                            })->orWhere(function ($direction): void {
                                $direction->whereColumn('member_blocks.blocked_id', 'member_interaction_notifications.recipient_id')->whereColumn('member_blocks.blocker_id', 'member_interaction_notifications.actor_id');
                            });
                        });
                    })->orderByDesc('id')->limit(50);
                if ($before !== null) {
                    $query->where('id', '<', $before);
                }
                $batch = $query->get();
                foreach ($batch as $row) {
                    $before = $row->id;
                    $key = $row->actor_id.':'.$row->event;
                    $visibility[$key] ??= $notifications->visible($request->user(), $row);
                    if ($visibility[$key]) {
                        $rows->push($row);
                        if ($rows->count() === 21) {
                            break 2;
                        }
                    }
                }
            } while ($batch->count() === 50);
            $next = $rows->count() > 20 ? Crypt::encryptString((string) $rows[19]->id) : null;
            $rows = $rows->take(20);
        } catch (QueryException $exception) {
            Log::warning('Interaction notifications could not be loaded.', ['exception' => get_class($exception)]);

            return response()->view('discovery.notification-error', ['cursor' => $input['cursor'] ?? null], 503)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('discovery.interaction-notifications', ['notifications' => $rows, 'nextCursor' => $next])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, int $id, SyntheticInteractionNotifications $notifications)
    {
        abort_unless(app(SyntheticSearchAccess::class)->viewerAllowed($request->user()), 403);
        try {
            DB::transaction(function () use ($request, $id, $notifications): void {
                $row = DB::table('member_interaction_notifications')->where('recipient_id', $request->user()->id)->where('id', $id)->first();
                abort_unless($row, 404);
                $members = User::query()->whereIn('id', [$row->recipient_id, $row->actor_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $recipient = $members->get($request->user()->id);
                abort_unless($recipient && $notifications->visible($recipient, $row), 404);
                DB::table('member_interaction_notifications')->where('recipient_id', $recipient->id)->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);
            });
        } catch (QueryException $exception) {
            return DiscoveryWriteFailure::retry($exception, 'discovery.interaction-notifications');
        }

        return to_route('discovery.interaction-notifications');
    }
}

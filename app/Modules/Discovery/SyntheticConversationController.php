<?php

namespace App\Modules\Discovery;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SyntheticConversationController extends Controller
{
    public function show(int $match)
    {
        Gate::authorize('access-synthetic-conversation', $match);
        $messages = DB::table('synthetic_chat_messages')->where('match_id', $match)->orderByDesc('id')->limit(100)->get(['body', 'created_at'])->reverse()->values();

        return response()->view('discovery.conversation', compact('match', 'messages'))->header('Cache-Control', 'private, no-store');
    }

    public function poll(int $match)
    {
        Gate::authorize('access-synthetic-conversation', $match);
        $messages = DB::table('synthetic_chat_messages')->where('match_id', $match)->orderByDesc('id')->limit(100)->get(['body', 'created_at'])->reverse()->values();

        return response()->json(['messages' => $messages])->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $match)
    {
        Gate::authorize('access-synthetic-conversation', $match);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        abort_if(trim($data['body']) === '', 422);
        DB::transaction(function () use ($request, $match, $data): void {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            Gate::authorize('access-synthetic-conversation', $match);
            DB::table('synthetic_chat_messages')->insert(['match_id' => $match, 'author_id' => $request->user()->id, 'body' => $data['body'], 'created_at' => now()]);
        });

        return to_route('discovery.conversation', $match);
    }
}

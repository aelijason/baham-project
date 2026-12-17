<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureMemberState
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        if ($user?->role === Role::Member) {
            if ($user->member_security_version && ! hash_equals($user->member_security_version, (string) $request->session()->get('member_auth_version'))) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return to_route('login')->with('status', 'Please sign in again to continue securely.');
            }
            if ($user->member_deactivated_at && $request->is('member', 'member/*') && ! $request->is('member/reactivate')) {
                return to_route('member.reactivate');
            }
        }

        return $next($request);
    }
}

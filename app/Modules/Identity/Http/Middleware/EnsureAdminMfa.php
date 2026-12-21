<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminMfa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAdminMfa
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        if ($user?->role !== Role::Admin) {
            return $next($request);
        }

        $mfa = AdminMfa::query()->where('user_id', $user->id)->first();
        if ($mfa?->confirmed_at && (! $mfa->auth_version || ! hash_equals($mfa->auth_version, (string) $request->session()->get('admin_mfa_version')))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('status', 'Please sign in again to verify your administrator account.');
        }

        // Preview routes are unconditionally closed by their own gate in production.
        // Preserve that denial without permitting access to a preview controller.
        if (app()->environment('production') && in_array('identity.preview', $request->route()?->gatherMiddleware() ?? [], true)) {
            return $next($request);
        }

        $required = app()->environment('production') || config('identity.admin_mfa_required', false);
        if ($required && ! $mfa?->confirmed_at && ! $request->routeIs('admin.settings.security', 'admin.mfa.start', 'admin.mfa.confirm', 'verification.notice', 'verification.check', 'verification.send', 'logout')) {
            return redirect()->route('admin.settings.security')->with('status', 'Set up two-factor authentication to access administrator features.');
        }

        return $next($request);
    }
}

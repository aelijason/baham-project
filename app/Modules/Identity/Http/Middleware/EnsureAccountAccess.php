<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\AccountAvailability;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Normal account release is independent of preview routes. */
class EnsureAccountAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app(AccountAvailability::class)->enabled()) {
            return $next($request);
        }

        if ($request->isMethod('GET') && $request->routeIs('login', 'register')) {
            return response()->view('public.'.$request->route()->getName())->header('Cache-Control', 'no-store');
        }

        abort(503, __('identity.closed'));
    }
}

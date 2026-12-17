<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // A workspace has one exact role; malformed route configuration must fail closed.
        abort_unless(count($roles) === 1, 403);
        $requiredRole = Role::tryFrom($roles[0]);
        abort_if($requiredRole === null, 403);

        Gate::authorize('access-workspace', [$requiredRole]);

        return $next($request);
    }
}

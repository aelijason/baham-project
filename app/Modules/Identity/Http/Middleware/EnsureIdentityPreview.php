<?php

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdentityPreview
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled =
            app()->environment(['local', 'testing'])
            && config('identity.preview_enabled')
            && in_array(config('mail.default'), ['log', 'array'], true);

        if (! $enabled && $request->isMethod('GET') && $request->routeIs('login', 'register')) {
            return response()->view('public.'.$request->route()->getName())->header('Cache-Control', 'no-store');
        }

        abort_unless($enabled, 503, __('identity.closed'));

        return $next($request);
    }
}

<?php

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale', $request->user()?->locale ?? 'en');
        // The administration workspace is English-only; do not alter the saved preference.
        App::setLocale($request->is('admin', 'admin/*') ? 'en' : (in_array($locale, ['en', 'ur'], true) ? $locale : 'en'));

        return $next($request);
    }
}

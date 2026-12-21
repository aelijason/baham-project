<?php

use App\Modules\Identity\Http\Middleware\EnsureAccountAccess;
use App\Modules\Identity\Http\Middleware\EnsureAdminMfa;
use App\Modules\Identity\Http\Middleware\EnsureIdentityPreview;
use App\Modules\Identity\Http\Middleware\EnsureMemberState;
use App\Modules\Identity\Http\Middleware\EnsureRole;
use App\Modules\Identity\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => EnsureRole::class, 'identity.preview' => EnsureIdentityPreview::class, 'identity.account' => EnsureAccountAccess::class]);
        $middleware->web(append: [SetLocale::class, AuthenticateSession::class, EnsureMemberState::class, EnsureAdminMfa::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn ($request) => route($request->user()->hasVerifiedEmail() ? $request->user()->role->value.'.home' : 'verification.notice'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'reset_token', 'birth_date', 'code', 'current_password', 'mfa_code', 'recovery_code', 'home_address']);
    })->create();

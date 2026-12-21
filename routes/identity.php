<?php

use App\Modules\Identity\Http\Controllers\AdminMfaController;
use App\Modules\Identity\Http\Controllers\MemberSecurityController;
use App\Modules\Identity\Http\Controllers\PasswordController;
use App\Modules\Identity\Http\Controllers\RegistrationController;
use App\Modules\Identity\Http\Controllers\SessionController;
use App\Modules\Identity\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['identity.account', 'guest'])->group(function (): void {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:identity-register');
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:identity-login');
    Route::get('/login/authenticator', [MemberSecurityController::class, 'challenge'])->name('mfa.challenge');
    Route::post('/login/authenticator', [MemberSecurityController::class, 'verify'])->middleware('throttle:member-mfa')->name('mfa.verify');
    Route::get('/login/admin-authenticator', [AdminMfaController::class, 'challenge'])->name('admin.mfa.challenge');
    Route::post('/login/admin-authenticator', [AdminMfaController::class, 'verify'])->middleware('throttle:admin-mfa')->name('admin.mfa.verify');
    Route::get('/forgot-password', [PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'send'])->middleware('throttle:identity-recovery')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:identity-recovery')->name('password.update');
});

Route::middleware(['identity.account', 'auth'])->group(function (): void {
    Route::get('/email/verify', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'legacy'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verify', [VerificationController::class, 'verify'])->middleware('throttle:identity-verification')->name('verification.check');
    Route::post('/email/verification-address', [VerificationController::class, 'changeEmail'])->middleware('throttle:identity-verification-resend')->name('verification.email');
    Route::post('/email/verification-notification', [VerificationController::class, 'resend'])->middleware('throttle:identity-verification-resend')->name('verification.send');
});

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');

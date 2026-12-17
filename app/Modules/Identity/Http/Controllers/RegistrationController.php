<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Support\ContactPhone;
use App\Modules\Identity\Support\RegistrationOptions;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('identity.auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = new User;
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'birth_date' => $data['birth_date'],
            'contact_phone' => filled($data['contact_phone'] ?? null) ? ContactPhone::normalize($data['contact_phone'], $data['phone_country'] ?? 'PK') : null,
            'profile_created_for' => $data['profile_created_for'],
            'candidate_role' => $data['candidate_role'],
            'registration_notices_acknowledged_at' => now(),
            'registration_notice_version' => RegistrationOptions::NOTICE_VERSION,
            'adult_declared_at' => now(),
            'locale' => app()->getLocale(),
            'role' => Role::Member,
            'email_verified_at' => null,
        ])->save();

        Auth::login($user);
        $request->session()->regenerate();
        try {
            event(new Registered($user));
        } catch (ValidationException $exception) {
            return to_route('verification.notice')->withErrors($exception->errors());
        }

        return to_route('verification.notice')->with('registration_created', true);
    }
}

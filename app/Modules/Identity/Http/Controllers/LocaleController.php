<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(['en', 'ur'])],
            'return_route' => ['required', Rule::in([
                ...array_map(fn ($key) => 'member.upcoming.'.$key, array_keys(config('member_navigation'))),
                'member.preferences',
                'member.recommended-matches',
                'discovery.saved-profiles', 'member.upcoming.saved_profiles',
                'discovery.profile-visitors', 'member.upcoming.profile_visitors',
                'discovery.unlocked-contacts', 'member.upcoming.unlocked_contacts',
                'home', 'how-it-works', 'membership', 'personal-matchmaking', 'about', 'faq',
                'contact', 'safety', 'privacy', 'terms', 'agent.apply', 'login', 'register',
                'password.request', 'password.reset', 'verification.notice', 'member.home', 'agent.home', 'admin.home', 'admin.members', 'admin.member', 'admin.deletions', 'admin.audit', 'profile.edit', 'synthetic.member', 'synthetic.queue', 'settings.edit', 'member.identity-verification', 'image-prototype.form', 'image-prototype.queue', 'discovery.preview', 'discovery.search', 'discovery.saved-searches', 'discovery.interests', 'discovery.photo-requests', 'discovery.interaction-notifications', 'discovery.admin-reports', 'discovery.blocked', 'discovery.notifications',
            ])],
            'reset_token' => ['nullable', 'required_if:return_route,password.reset', 'string', 'max:256', 'regex:/^[A-Za-z0-9_-]+$/'],
            'reset_email' => ['nullable', 'string', 'email', 'max:254'],
            'admin_member' => ['nullable', 'required_if:return_route,admin.member', 'integer', 'min:1'],
        ]);
        $request->session()->put('locale', $data['locale']);
        if ($request->user()) {
            $request->user()->forceFill(['locale' => $data['locale']])->save();
        }

        return to_route($data['return_route'], $data['return_route'] === 'password.reset'
            ? ['token' => $data['reset_token'], 'email' => $data['reset_email'] ?? null]
            : ($data['return_route'] === 'admin.member' ? ['member' => $data['admin_member']] : []));
    }
}

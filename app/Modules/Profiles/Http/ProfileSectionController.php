<?php

namespace App\Modules\Profiles\Http;

use App\Http\Controllers\Controller;
use App\Modules\Profiles\ProfileEditor;
use Illuminate\Http\RedirectResponse;

class ProfileSectionController extends Controller
{
    public function update(ProfileSectionRequest $request, string $section): RedirectResponse
    {
        ProfileEditor::save($request->user(), $section, $request->validated());
        if ($section === 'partner') {
            return to_route('member.preferences')->with('preferences_saved', true);
        }
        if (in_array($section, ['privacy', 'security', 'notifications'], true)) {
            return redirect(route('settings.edit', ['section' => $section === 'security' ? 'account' : $section]))->with('toast', __('profile.saved'));
        }
        $sections = ['basic', 'location', 'career', 'family', 'contact', 'culture', 'lifestyle'];
        $next = $request->validated('intent') === 'continue' ? ($sections[array_search($section, $sections) + 1] ?? 'photos') : $section;

        return redirect(route('profile.edit').'#profile-section-'.$next)->with('toast', __('profile.saved'));
    }
}

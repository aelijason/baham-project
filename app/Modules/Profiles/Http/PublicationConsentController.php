<?php

namespace App\Modules\Profiles\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PublicationConsentController extends Controller
{
    public function update(Request $request)
    {
        Gate::authorize('manage-profile');
        $rules = ['action' => ['required', Rule::in(['grant', 'withdraw'])]];
        if ($request->input('action') === 'grant') {
            $rules['candidate_declaration'] = ['required', 'accepted'];
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            DB::table('profile_publication_consents')->updateOrInsert(['user_id' => $request->user()->id], [
                'consented_at' => $data['action'] === 'grant' ? now() : null,
                'withdrawn_at' => $data['action'] === 'withdraw' ? now() : null,
                'version' => 'candidate-publication-v1', 'updated_at' => now(), 'created_at' => now(),
            ]);
            DB::table('member_profile_events')->insert(['user_id' => $request->user()->id, 'section' => 'publication', 'action' => $data['action'], 'created_at' => now()]);
            app(ProfileSearchIndex::class)->refresh($user);
        });

        $destination = $request->input('return_to') === 'privacy'
            ? route('settings.edit', ['section' => 'privacy'])
            : route('member.home').'#profile-visibility';

        return redirect($destination)->with('status', $data['action'] === 'grant' ? 'Publication consent recorded.' : 'Publication consent withdrawn.');
    }
}

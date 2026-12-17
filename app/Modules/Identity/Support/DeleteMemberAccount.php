<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DeleteMemberAccount
{
    public function delete(User $member, string $password): void
    {
        $deletionAllowed = app()->environment(['local', 'testing'])
            || (app()->environment('staging') && config('identity.staging_verification_enabled'));
        abort_unless($deletionAllowed, 503, __('member.deletion_unavailable'));

        DB::transaction(function () use ($member, $password): void {
            $locked = User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($locked)->authorize('manage-member-settings');
            abort_unless($locked->role === Role::Member, 403);
            if (! Hash::check($password, $locked->password)) {
                throw ValidationException::withMessages(['password' => __('auth.password')]);
            }

            // Clean private uploads before their database references are removed.
            $keys = DB::table('identity_verification_files')
                ->whereIn('verification_id', DB::table('identity_verifications')->select('id')->where('user_id', $locked->id))
                ->pluck('storage_key')->all();
            $keys = array_merge($keys, DB::table('member_profile_photos')->where('user_id', $locked->id)->pluck('storage_key')->all());
            $keys = array_merge($keys, DB::table('identity_file_cleanup')->where('user_id', $locked->id)->pluck('storage_key')->all());
            $keys = array_merge($keys, DB::table('synthetic_verifications')->where('user_id', $locked->id)->whereNotNull('fixture_key')->pluck('fixture_key')->all());
            $keys = array_merge($keys, DB::table('image_verification_prototype_files')
                ->whereIn('verification_id', DB::table('image_verification_prototypes')->select('id')->where('user_id', $locked->id))
                ->pluck('storage_key')->all());

            foreach (array_unique($keys) as $key) {
                if (! Storage::disk('local')->delete($key)) {
                    throw ValidationException::withMessages(['confirm' => __('member.deletion_failed')]);
                }
            }
            DB::table('identity_file_cleanup')->where('user_id', $locked->id)->delete();

            // These legacy preview tables use restrictive foreign keys rather than cascades.
            $syntheticIds = DB::table('synthetic_verifications')->where('user_id', $locked->id)->pluck('id');
            DB::table('synthetic_review_events')->whereIn('verification_id', $syntheticIds)->delete();
            DB::table('synthetic_review_events')->where('reviewer_id', $locked->id)->delete();
            DB::table('synthetic_review_images')->whereIn('verification_id', $syntheticIds)->delete();
            DB::table('synthetic_verifications')->where('reviewer_id', $locked->id)->update(['reviewer_id' => null]);
            DB::table('synthetic_verifications')->where('user_id', $locked->id)->delete();

            $prototypeIds = DB::table('image_verification_prototypes')->where('user_id', $locked->id)->pluck('id');
            DB::table('image_verification_prototype_events')->whereIn('verification_id', $prototypeIds)->delete();
            DB::table('image_verification_prototype_events')->where('actor_id', $locked->id)->delete();
            DB::table('image_verification_prototype_files')->whereIn('verification_id', $prototypeIds)->delete();
            DB::table('image_verification_prototypes')->where('user_id', $locked->id)->delete();
            DB::table('guided_capture_sessions')->where('user_id', $locked->id)->delete();
            DB::table('synthetic_admin_events')->where('user_id', $locked->id)->delete();
            DB::table('profiles')->where('user_id', $locked->id)->delete();
            DB::table('preferences')->where('user_id', $locked->id)->delete();
            DB::table('deletion_requests')->where('user_id', $locked->id)->delete();
            DB::table('admin_access_events')->where('member_id', $locked->id)->delete();
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();

            if (! $locked->delete()) {
                throw ValidationException::withMessages(['confirm' => __('member.deletion_failed')]);
            }
        });
    }
}

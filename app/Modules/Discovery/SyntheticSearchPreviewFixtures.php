<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileFields;
use App\Modules\Verification\SyntheticPreview;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/** Non-production, isolated test data. No existing account is changed. */
final class SyntheticSearchPreviewFixtures
{
    public function create(): void
    {
        $database = config('database.connections.sqlite.database');
        $preview = realpath(database_path('search-preview.sqlite'));
        $allowed = (app()->environment('local') && $preview && realpath((string) $database) === $preview)
            || (app()->environment('testing') && app()->runningUnitTests() && $database === ':memory:');
        if (! $allowed || ! SyntheticPreview::enabled() || ! extension_loaded('gd')) {
            throw new LogicException('Expanded fixtures require the isolated synthetic preview.');
        }
        $viewer = User::query()->where('email', 'bahamdemo-viewer@example.test')->first();
        $emails = array_map(fn ($i) => sprintf('bahamdemo-candidate%02d@example.test', $i), range(1, 22));
        if (! $viewer || $viewer->role !== Role::Member || User::query()->whereIn('email', $emails)->exists()) {
            throw new LogicException('The base fixture is missing or expanded fixtures already exist; no accounts changed.');
        }
        $files = [];
        try {
            DB::transaction(function () use ($viewer, $emails, &$files): void {
                $viewer = User::query()->whereKey($viewer->id)->lockForUpdate()->firstOrFail();
                $admin = User::query()->where('email', 'bahamdemo-admin@example.test')->first();
                if ($admin && $admin->role !== Role::Admin) {
                    throw new LogicException('The preview admin address is already in use.');
                }
                if (! $admin) {
                    $admin = new User;
                    $admin->forceFill(['name' => 'Synthetic Preview Administrator', 'email' => 'bahamdemo-admin@example.test', 'password' => '!', 'role' => Role::Admin, 'email_verified_at' => now()])->save();
                    DB::table('users')->where('id', $admin->id)->update(['password' => '!']);
                    DB::table('synthetic_admin_events')->insert(['user_id' => $admin->id, 'action' => 'local_test_created', 'occurred_at' => now()]);
                }
                $candidates = [];
                foreach ($emails as $offset => $email) {
                    $number = $offset + 1;
                    $country = ['PK', 'GB', 'US', 'CA'][$offset % 4];
                    $state = array_key_first(ProfileFields::states($country));
                    $city = array_key_first(ProfileFields::cities($country, $state));
                    if (! $state || ! $city) {
                        throw new LogicException('Canonical synthetic location data is unavailable.');
                    }
                    $user = new User;
                    $user->forceFill(['name' => 'Synthetic Candidate '.$number, 'email' => $email, 'password' => '!', 'email_verified_at' => now(), 'birth_date' => sprintf('%04d-06-15', 1980 + ($offset % 20)), 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride'])->save();
                    DB::table('users')->where('id', $user->id)->update(['password' => $viewer->getRawOriginal('password')]);
                    $profile = new Profile;
                    $profile->forceFill(['user_id' => $user->id, 'display_name' => 'Synthetic Candidate', 'gender' => 'female', 'marital_status' => ['Never married', 'Divorced', 'Widowed', 'Separated'][$offset % 4], 'country' => $country, 'city' => $city, 'education' => ["Bachelor's", "Master's", 'Diploma', 'Intermediate'][$offset % 4], 'occupation' => ['Teacher', 'Engineer', 'Nurse', 'Developer'][$offset % 4], 'visible' => true])->save();
                    $details = new MemberProfileDetails;
                    $details->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => $country, 'state' => $state], 'career' => ['employment_status' => 'Employed'], 'privacy' => ['photo_visibility' => $offset % 5 === 0 ? 'hidden' : 'approved', 'interests_from' => 'eligible', 'disclose_family' => $offset % 2 === 0, 'disclose_partner' => $offset % 3 === 0, 'disclose_lifestyle' => $offset % 4 === 0, 'disclose_religion' => $offset % 2 === 0, 'disclose_ethnicity' => $offset % 2 === 0], 'basic' => ['height' => (string) (60 + $offset % 10)], 'culture' => ['religion' => 'Islam', 'sect' => $offset % 2 ? 'Sunni' : 'Shia', 'ethnicity' => ['Hazara'], 'consented_at' => now()->toIso8601String(), 'ethnicity_search_consented_at' => $offset % 2 === 0 ? now()->toIso8601String() : null], 'family' => ['family_type' => 'Joint family'], 'lifestyle' => ['diet' => 'Vegetarian'], 'partner' => ['accept_children' => 'yes', 'overseas' => 'yes'], 'notifications' => ['new_interest' => true, 'mutual_match' => true, 'photo_access' => true]]])->save();
                    $canvas = imagecreatetruecolor(320, 240);
                    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 226, 239, 221));
                    imagestring($canvas, 5, 45, 110, 'SYNTHETIC DEMO ONLY', imagecolorallocate($canvas, 20, 60, 45));
                    ob_start();
                    imagejpeg($canvas, null, 85);
                    $jpeg = ob_get_clean();
                    imagedestroy($canvas);
                    $photoId = (string) Str::uuid();
                    $key = 'search-demo/bahamdemo/'.$photoId.'.enc';
                    if (! Storage::disk('local')->put($key, Crypt::encryptString($jpeg))) {
                        throw new LogicException('Unable to save a synthetic image.');
                    }
                    $files[] = $key;
                    (new MemberProfilePhoto)->forceFill(['id' => $photoId, 'user_id' => $user->id, 'storage_key' => $key, 'is_primary' => true, 'status' => 'approved'])->save();
                    DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'synthetic-demo', 'created_at' => now(), 'updated_at' => now()]);
                    if ($offset < 4) {
                        DB::table('identity_verifications')->insert(['user_id' => $user->id, 'method' => $offset % 2 ? 'face' : 'cnic', 'status' => 'approved', 'consented_at' => now(), 'consent_version' => 'synthetic-demo-only', 'submitted_at' => now(), 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                        $user->forceFill(['identity_verified_at' => now()])->save();
                    }
                    app(ProfileSearchIndex::class)->refresh($user);
                    $candidates[] = $user;
                }
                foreach ($candidates as $offset => $candidate) {
                    $interestId = DB::table('member_interest_requests')->insertGetId(['sender_id' => $candidate->id, 'recipient_id' => $viewer->id, 'status' => $offset === 0 ? 'accepted' : 'pending', 'created_at' => now(), 'updated_at' => now()]);
                    app(SyntheticInteractionNotifications::class)->record($viewer, $candidate, 'interest_received', $interestId);
                }
                DB::table('member_saved_profiles')->insert(['user_id' => $viewer->id, 'target_id' => $candidates[0]->id, 'created_at' => now(), 'updated_at' => now()]);
                (new MemberSavedSearch)->forceFill(['user_id' => $viewer->id, 'name' => 'Synthetic multi-value search', 'filters' => ['country_values' => ['PK', 'GB'], 'education_values' => ["Bachelor's", "Master's"]]])->save();
                DB::table('member_photo_access_requests')->insert(['requester_id' => $viewer->id, 'owner_id' => $candidates[1]->id, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('member_photo_access_requests')->insert(['requester_id' => $viewer->id, 'owner_id' => $candidates[2]->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                app(MemberBlocks::class)->block($viewer, $candidates[21]);
                foreach (['pending', 'under_review'] as $offset => $status) {
                    $report = DB::table('synthetic_member_reports')->insertGetId(['reporter_id' => $viewer->id, 'target_id' => $candidates[$offset + 3]->id, 'reason' => 'other', 'description' => Crypt::encryptString('Synthetic demonstration report.'), 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('synthetic_member_report_events')->insert(['report_id' => $report, 'actor_id' => $viewer->id, 'action' => 'submitted', 'created_at' => now()]);
                    if ($status === 'under_review') {
                        DB::table('synthetic_member_report_events')->insert(['report_id' => $report, 'actor_id' => $admin->id, 'action' => 'under_review', 'created_at' => now()]);
                    }
                }
            });
        } catch (\Throwable $exception) {
            foreach ($files as $file) {
                if (! Storage::disk('local')->delete($file)) {
                    throw new LogicException('Synthetic preview image cleanup failed.', previous: $exception);
                }
            }
            throw $exception;
        }
    }
}

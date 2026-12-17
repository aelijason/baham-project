<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Verification\SyntheticPreview;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/** Local synthetic fixtures only; existing accounts are never changed. */
final class SyntheticSearchDemo
{
    public function create(string $prefix, string $password): array
    {
        return $this->provision($prefix, $password);
    }

    public function createLocked(string $prefix): array
    {
        if (! $this->isolatedPreview()) {
            throw new LogicException('Locked demo setup is limited to the isolated preview database.');
        }

        return $this->provision($prefix, null);
    }

    public function setPreviewPassword(string $prefix, string $password): void
    {
        if (! $this->isolatedPreview() || ! SyntheticPreview::enabled() || ! preg_match('/^[a-z0-9]{3,18}$/D', $prefix) || strlen($password) < 12 || strlen($password) > 72) {
            throw new LogicException('Unavailable outside the isolated preview, or invalid password.');
        }
        $required = array_map(fn ($suffix) => $prefix.'-'.$suffix.'@example.test', ['viewer', 'visible', 'private', 'incomplete']);
        $emails = $required;
        if ($prefix === 'bahamdemo') {
            foreach (range(1, 22) as $number) {
                $emails[] = sprintf('%s-candidate%02d@example.test', $prefix, $number);
            }
        }
        DB::transaction(function () use ($emails, $required, $password): void {
            // The viewer lock serializes password changes with fixture expansion.
            $viewer = User::query()->where('email', $required[0])->lockForUpdate()->first();
            if (! $viewer) {
                throw new LogicException('The expected synthetic demo accounts were not found.');
            }
            $users = User::query()->whereIn('email', $emails)->orderBy('id')->lockForUpdate()->get();
            if (array_diff($required, $users->pluck('email')->all()) || $users->contains(fn ($user) => $user->role !== Role::Member || ! str_ends_with(strtolower($user->email), '@example.test'))) {
                throw new LogicException('The expected synthetic demo accounts were not found.');
            }
            foreach ($users as $user) {
                $user->forceFill(['password' => $password, 'member_security_version' => Str::random(40), 'remember_token' => Str::random(60)])->save();
            }
        });
    }

    public function setPreviewAdminPassword(string $password): void
    {
        if (! $this->isolatedPreview() || ! SyntheticPreview::enabled() || strlen($password) < 12 || strlen($password) > 72) {
            throw new LogicException('Unavailable outside the isolated preview, or invalid password.');
        }
        DB::transaction(function () use ($password): void {
            $admin = User::query()->where('email', 'bahamdemo-admin@example.test')->lockForUpdate()->first();
            if (! $admin || $admin->role !== Role::Admin) {
                throw new LogicException('The isolated synthetic preview administrator was not found.');
            }
            $admin->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });
    }

    private function isolatedPreview(): bool
    {
        $database = config('database.connections.sqlite.database');
        $preview = realpath(database_path('search-preview.sqlite'));

        return (app()->environment('local') && $preview && realpath((string) $database) === $preview)
            || (app()->environment('testing') && app()->runningUnitTests() && $database === ':memory:');
    }

    private function provision(string $prefix, ?string $password): array
    {
        $database = config('database.connections.sqlite.database');
        $localDatabase = realpath(database_path('database.sqlite'));
        $local = app()->environment('local') && (($localDatabase && realpath((string) $database) === $localDatabase) || $this->isolatedPreview());
        $isolatedTest = app()->environment('testing') && app()->runningUnitTests() && $database === ':memory:';
        if ((! $local && ! $isolatedTest) || ! SyntheticPreview::enabled() || ! extension_loaded('gd')) {
            throw new LogicException('Synthetic search demo is unavailable in this environment.');
        }
        if (! preg_match('/^[a-z0-9]{3,18}$/D', $prefix) || ($password !== null && (strlen($password) < 12 || strlen($password) > 72))) {
            throw new LogicException('Invalid demo prefix or password length.');
        }
        $emails = array_map(fn ($suffix) => $prefix.'-'.$suffix.'@example.test', ['viewer', 'visible', 'private', 'incomplete']);
        if (User::query()->whereIn('email', $emails)->exists()) {
            throw new LogicException('A demo account with this prefix already exists; no account was changed.');
        }
        $files = [];
        try {
            DB::transaction(function () use ($emails, $prefix, $password, &$files): void {
                foreach ($emails as $position => $email) {
                    $user = new User;
                    $user->forceFill(['name' => 'Synthetic Demo '.($position + 1), 'email' => $email, 'password' => $password ?? '!', 'email_verified_at' => now(), 'birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => $position === 0 ? 'groom' : 'bride'])->save();
                    if ($password === null) {
                        // An invalid password hash cannot authenticate; it is replaced only after the owner chooses a password locally.
                        DB::table('users')->where('id', $user->id)->update(['password' => '!']);
                    }
                    $profile = new Profile;
                    $profile->forceFill(['user_id' => $user->id, 'display_name' => 'Example Member', 'gender' => $position === 0 ? 'male' : 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => $position === 1 ? 'Lahore' : 'Quetta', 'education' => $position === 3 ? null : "Bachelor's", 'visible' => $position !== 3])->save();
                    $details = new MemberProfileDetails;
                    $details->forceFill(['user_id' => $user->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => $position === 1 ? 'Punjab' : 'Balochistan'], 'career' => ['employment_status' => 'Student'], 'privacy' => ['photo_visibility' => $position === 2 ? 'hidden' : 'approved', 'interests_from' => 'eligible', 'disclose_family' => $position === 1, 'disclose_partner' => $position === 1], 'family' => ['family_type' => 'Joint family'], 'partner' => ['accept_children' => 'yes', 'overseas' => 'yes'], 'notifications' => ['new_interest' => true, 'mutual_match' => true, 'photo_access' => true]]])->save();
                    if ($position === 0) {
                        (new Preference)->forceFill(['user_id' => $user->id, 'gender' => 'female', 'age_max' => 40, 'locations' => 'PK', 'education' => "Bachelor's, Master's"])->save();
                    }
                    if ($position !== 3) {
                        $canvas = imagecreatetruecolor(320, 240);
                        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 226, 239, 221));
                        imagestring($canvas, 5, 45, 110, 'SYNTHETIC DEMO ONLY', imagecolorallocate($canvas, 20, 60, 45));
                        ob_start();
                        imagejpeg($canvas, null, 85);
                        $jpeg = ob_get_clean();
                        imagedestroy($canvas);
                        $id = (string) Str::uuid();
                        $key = 'search-demo/'.$prefix.'/'.$id.'.enc';
                        if (! Storage::disk('local')->put($key, Crypt::encryptString($jpeg))) {
                            throw new LogicException('Unable to save a synthetic image.');
                        }
                        $files[] = $key;
                        (new MemberProfilePhoto)->forceFill(['id' => $id, 'user_id' => $user->id, 'storage_key' => $key, 'is_primary' => true, 'status' => 'approved'])->save();
                        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'synthetic-demo', 'created_at' => now(), 'updated_at' => now()]);
                    }
                    app(ProfileSearchIndex::class)->refresh($user);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($files as $file) {
                if (! Storage::disk('local')->delete($file)) {
                    throw new LogicException('Synthetic demo image cleanup failed.', previous: $exception);
                }
            }
            throw $exception;
        }

        return $emails;
    }
}

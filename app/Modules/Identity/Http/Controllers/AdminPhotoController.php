<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\AdminPhoto;
use App\Modules\Identity\Support\AdminSecurityNotifications;
use App\Modules\Verification\Images\ImagePreparationException;
use App\Modules\Verification\Images\ImagePreparer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminPhotoController extends Controller
{
    private function cleanup(string $key): void
    {
        if (Storage::disk('local')->delete($key)) {
            DB::table('identity_file_cleanup')->where('storage_key', $key)->delete();
        }
    }

    public function show(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $photo = AdminPhoto::query()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($photo->storage_key), 404);

        return response(Crypt::decryptString(Storage::disk('local')->get($photo->storage_key)), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="admin-avatar.jpg"']);
    }

    public function store(Request $request, ImagePreparer $preparer)
    {
        Gate::authorize('access-admin-workspace');
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        try {
            $bytes = file_get_contents($request->file('photo')->getRealPath());
            if (! is_string($bytes)) {
                throw new ImagePreparationException('Image could not be read.');
            }
            $prepared = $preparer->prepare($bytes);
            $source = imagecreatefromstring($prepared->jpeg);
            if ($source === false) {
                throw new ImagePreparationException('Image could not be decoded.');
            }
            $scale = min(1, 400 / max($prepared->width, $prepared->height));
            $width = max(1, (int) round($prepared->width * $scale));
            $height = max(1, (int) round($prepared->height * $scale));
            $canvas = imagecreatetruecolor($width, $height);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $prepared->width, $prepared->height);
            ob_start();
            try {
                if (! imagejpeg($canvas, null, 85)) {
                    throw new ImagePreparationException('Image could not be encoded.');
                }
                $jpeg = ob_get_contents();
            } finally {
                ob_end_clean();
                imagedestroy($source);
                imagedestroy($canvas);
            }
            if (! is_string($jpeg) || $jpeg === '') {
                throw new ImagePreparationException('Image could not be encoded.');
            }
        } catch (ImagePreparationException) {
            throw ValidationException::withMessages(['photo' => 'Choose a valid JPEG, PNG or WebP image up to 2 MB.']);
        }

        $key = 'admin-photos/'.$request->user()->id.'/'.Str::uuid().'.enc';
        $old = null;
        // Register the new file before writing so interrupted uploads can be cleaned up.
        DB::table('identity_file_cleanup')->insert(['user_id' => $request->user()->id, 'storage_key' => $key, 'not_before' => now()->addDay(), 'created_at' => now()]);
        try {
            if (! Storage::disk('local')->put($key, Crypt::encryptString($jpeg))) {
                throw new \RuntimeException('Private image storage unavailable.');
            }
            DB::transaction(function () use ($request, $key, &$old): void {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                Gate::forUser($user)->authorize('access-admin-workspace');
                $photo = AdminPhoto::query()->where('user_id', $user->id)->first() ?? new AdminPhoto;
                $old = $photo->storage_key;
                if ($old) {
                    DB::table('identity_file_cleanup')->insertOrIgnore(['user_id' => $user->id, 'storage_key' => $old, 'not_before' => now(), 'created_at' => now()]);
                }
                $photo->forceFill(['user_id' => $user->id, 'storage_key' => $key])->save();
                DB::table('identity_file_cleanup')->where('storage_key', $key)->delete();
                $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_photo_updated', 'occurred_at' => now()]);
                app(AdminSecurityNotifications::class)->record($user, 'photo_updated', $audit);
            });
        } catch (\Throwable $exception) {
            $this->cleanup($key);
            report(new \RuntimeException('Administrator photo update failed.'));
            throw ValidationException::withMessages(['photo' => 'Your photograph could not be saved. Please try again.']);
        }
        if ($old) {
            $this->cleanup($old);
        }

        return to_route('admin.settings')->with('status', 'Profile photograph updated.');
    }

    public function destroy(Request $request)
    {
        Gate::authorize('access-admin-workspace');
        $request->validate(['confirm' => ['accepted']]);
        $key = DB::transaction(function () use ($request): ?string {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-admin-workspace');
            $photo = AdminPhoto::query()->where('user_id', $user->id)->first();
            if (! $photo) {
                return null;
            }
            $key = $photo->storage_key;
            DB::table('identity_file_cleanup')->insertOrIgnore(['user_id' => $user->id, 'storage_key' => $key, 'not_before' => now(), 'created_at' => now()]);
            $photo->delete();
            $audit = DB::table('admin_access_events')->insertGetId(['actor_id' => $user->id, 'action' => 'admin_photo_removed', 'occurred_at' => now()]);
            app(AdminSecurityNotifications::class)->record($user, 'photo_removed', $audit);

            return $key;
        });
        if ($key) {
            $this->cleanup($key);
        }

        return to_route('admin.settings')->with('status', 'Profile photograph removed.');
    }
}

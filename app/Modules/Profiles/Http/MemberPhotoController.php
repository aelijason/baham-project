<?php

namespace App\Modules\Profiles\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberPhotoController extends Controller
{
    public function store(Request $request)
    {
        Gate::authorize('manage-member-photo');
        $request->validate(['photos' => ['required', 'array', 'min:1', 'max:6'], 'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'], 'replace_photo' => ['nullable', 'uuid'],
            'crop_x' => ['nullable', 'integer', 'min:0', 'max:10000'], 'crop_y' => ['nullable', 'integer', 'min:0', 'max:10000'], 'crop_size' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $stored = [];
        $replacedKey = null;
        try {
            DB::transaction(function () use ($request, &$stored, &$replacedKey): void {
                $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $existing = MemberProfilePhoto::query()->where('user_id', $request->user()->id)->count();
                $replaced = $request->filled('replace_photo') ? $this->photo($request, $request->input('replace_photo')) : null;
                if ($replaced && count($request->file('photos')) !== 1) {
                    throw ValidationException::withMessages(['photos' => 'Choose one photo to replace this image.']);
                }
                if ($existing - (int) (bool) $replaced + count($request->file('photos')) > 6) {
                    throw ValidationException::withMessages(['photos' => 'Keep one profile photo and up to five additional photos.']);
                }
                foreach ($request->file('photos') as $index => $file) {
                    $size = @getimagesize($file->getRealPath());
                    if (! $size || $size[0] * $size[1] > 16000000 || min($size[0], $size[1]) < 100) {
                        throw ValidationException::withMessages(['photos' => 'Use a JPG, PNG or WebP between 100px and 16 megapixels.']);
                    }
                    $image = @imagecreatefromstring(file_get_contents($file->getRealPath()));
                    if (! $image) {
                        throw ValidationException::withMessages(['photos' => 'This image could not be decoded.']);
                    }
                    try {
                        $length = min($size[0], $size[1]);
                        $x = intdiv($size[0] - $length, 2);
                        $y = intdiv($size[1] - $length, 2);
                        if ($index === 0 && $request->filled('crop_size')) {
                            $length = (int) $request->crop_size;
                            $x = (int) $request->input('crop_x', 0);
                            $y = (int) $request->input('crop_y', 0);
                            if ($x + $length > $size[0] || $y + $length > $size[1]) {
                                throw ValidationException::withMessages(['photos' => 'The square crop must stay inside the photo.']);
                            }
                        }
                        $square = imagecreatetruecolor(1000, 1000);
                        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
                        imagecopyresampled($square, $image, 0, 0, $x, $y, 1000, 1000, $length, $length);
                        ob_start();
                        imagejpeg($square, null, 85);
                        $bytes = ob_get_clean();
                        imagedestroy($square);
                    } finally {
                        imagedestroy($image);
                    }
                    $id = (string) Str::uuid();
                    $key = 'member-photos/'.$request->user()->id.'/'.$id.'.enc';
                    if (! Storage::disk('local')->put($key, Crypt::encryptString($bytes))) {
                        throw new \RuntimeException('Private photo storage unavailable.');
                    }
                    $stored[] = $key;
                    $photo = new MemberProfilePhoto;
                    $photo->forceFill(['id' => $id, 'user_id' => $request->user()->id, 'storage_key' => $key, 'is_primary' => $replaced ? $replaced->is_primary : ($existing === 0 && $index === 0), 'status' => 'pending'])->save();
                }
                if ($replaced) {
                    $replacedKey = $replaced->storage_key;
                    $replaced->delete();
                }
                DB::table('member_profile_events')->insert(['user_id' => $request->user()->id, 'section' => 'photos', 'action' => 'uploaded', 'created_at' => now()]);
                app(ProfileSearchIndex::class)->refresh($user);
            });
        } catch (\Throwable $error) {
            foreach ($stored as $key) {
                Storage::disk('local')->delete($key);
            }
            if ($error instanceof ValidationException) {
                throw $error;
            }
            report(new \RuntimeException('Private photo upload failed.'));
            throw ValidationException::withMessages(['photos' => 'Your photos could not be saved. Please try again.']);
        }

        if ($replacedKey && ! Storage::disk('local')->delete($replacedKey)) {
            report(new \RuntimeException('Replaced private photo could not be removed from storage.'));
        }

        return to_route('profile.edit')->withFragment('profile-section-photos')->with('toast', 'Photos saved privately. Review is pending; other members cannot view them.');
    }

    private function photo(Request $request, string $photo): MemberProfilePhoto
    {
        $record = MemberProfilePhoto::query()->where('user_id', $request->user()->id)->findOrFail($photo);
        Gate::authorize('manage-member-photo', [$record]);

        return $record;
    }

    public function show(Request $request, string $photo)
    {
        $record = $this->photo($request, $photo);
        abort_unless(Storage::disk('local')->exists($record->storage_key), 404);

        return response(Crypt::decryptString(Storage::disk('local')->get($record->storage_key)), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="profile-photo.jpg"']);
    }

    public function primary(Request $request, string $photo)
    {
        DB::transaction(function () use ($request, $photo): void {
            User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $record = $this->photo($request, $photo);
            MemberProfilePhoto::query()->where('user_id', $request->user()->id)->update(['is_primary' => false]);
            $record->is_primary = true;
            $record->save();
            DB::table('member_profile_events')->insert(['user_id' => $request->user()->id, 'section' => 'photos', 'action' => 'primary', 'created_at' => now()]);
        });

        return to_route('profile.edit')->withFragment('profile-section-photos')->with('toast', 'Primary photo updated.');
    }

    public function destroy(Request $request, string $photo)
    {
        $request->validate(['confirm' => ['accepted']]);
        DB::transaction(function () use ($request, $photo): void {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $record = $this->photo($request, $photo);
            if (! Storage::disk('local')->delete($record->storage_key)) {
                throw ValidationException::withMessages(['photos' => 'The photo could not be removed. Please try again.']);
            }
            $primary = $record->is_primary;
            $record->delete();
            if ($primary) {
                MemberProfilePhoto::query()->where('user_id', $request->user()->id)->oldest()->first()?->forceFill(['is_primary' => true])->save();
            }
            DB::table('member_profile_events')->insert(['user_id' => $request->user()->id, 'section' => 'photos', 'action' => 'removed', 'created_at' => now()]);
            app(ProfileSearchIndex::class)->refresh($user);
        });

        return to_route('profile.edit')->withFragment('profile-section-photos')->with('toast', 'Photo removed.');
    }
}

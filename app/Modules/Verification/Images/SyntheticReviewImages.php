<?php

namespace App\Modules\Verification\Images;

use App\Models\User;
use App\Modules\Verification\Models\SyntheticVerification;
use App\Modules\Verification\SyntheticPreview;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SyntheticReviewImages
{
    public function create(User $member, SyntheticVerification $record, string $method): void
    {
        abort_unless(SyntheticPreview::enabled(), 403);
        Gate::forUser($member)->authorize('submit-synthetic-verification', [$record]);
        abort_unless(extension_loaded('gd') && extension_loaded('fileinfo'), 503);
        $positions = match ($method) {
            'face' => ['front', 'left', 'right'],
            'cnic' => ['front', 'back'],
            default => abort(422),
        };
        $keys = [];
        try {
            foreach ($positions as $position) {
                $canvas = imagecreatetruecolor(320, 200);
                $white = imagecolorallocate($canvas, 255, 255, 255);
                $dark = imagecolorallocate($canvas, 15, 65, 50);
                imagefill($canvas, 0, 0, $white);
                imagestring($canvas, 5, 30, 65, 'SYNTHETIC TEST', $dark);
                imagestring($canvas, 4, 30, 100, strtoupper($method.' '.$position), $dark);
                ob_start();
                imagepng($canvas);
                $bytes = ob_get_clean();
                imagedestroy($canvas);
                $prepared = app(ImagePreparer::class)->prepare($bytes);
                $key = 'verification-synthetic-images/'.Str::uuid().'.enc';
                if (! Storage::disk('local')->put($key, Crypt::encryptString(base64_encode($prepared->jpeg)), ['visibility' => 'private'])) {
                    throw new ImagePreparationException('Could not store synthetic image.');
                }
                $keys[$position] = $key;
            }
            DB::transaction(function () use ($record, $keys): void {
                $locked = SyntheticVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->status === 'pending', 409);
                abort_if(DB::table('synthetic_review_images')->where('verification_id', $locked->id)->exists(), 409);
                foreach ($keys as $position => $key) {
                    DB::table('synthetic_review_images')->insert(['verification_id' => $locked->id, 'position' => $position, 'storage_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($keys as $key) {
                Storage::disk('local')->delete($key);
            }
            throw $exception;
        }
    }

    public function view(User $reviewer, SyntheticVerification $record, string $position): string
    {
        abort_unless(SyntheticPreview::enabled(), 403);
        Gate::forUser($reviewer)->authorize('review-synthetic-verification', [$record]);
        abort_unless(in_array($position, ['front', 'left', 'right', 'back'], true), 404);
        $image = DB::table('synthetic_review_images')->where('verification_id', $record->id)->where('position', $position)->first();
        abort_if($image === null, 404);
        $data = Storage::disk('local')->get($image->storage_key);
        abort_if($data === null, 404);
        $jpeg = base64_decode(Crypt::decryptString($data), true);
        abort_if($jpeg === false, 404);
        DB::table('synthetic_image_access_events')->insert(['verification_id' => $record->id, 'reviewer_id' => $reviewer->id, 'position' => $position, 'accessed_at' => now()]);

        return $jpeg;
    }

    public function removeRejected(User $member, SyntheticVerification $record): void
    {
        abort_unless(SyntheticPreview::enabled(), 403);
        DB::transaction(function () use ($member, $record): void {
            $locked = SyntheticVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($member)->authorize('submit-synthetic-verification', [$locked]);
            if (! in_array($locked->status, ['rejected', 'cancelled'], true)) {
                throw ValidationException::withMessages(['status' => 'Images can be removed after a test rejection or restart.']);
            }
            $images = DB::table('synthetic_review_images')->where('verification_id', $locked->id)->get();
            foreach ($images as $image) {
                if (Storage::disk('local')->exists($image->storage_key) && ! Storage::disk('local')->delete($image->storage_key)) {
                    throw new ImagePreparationException('Could not remove synthetic image.');
                }
            }
            DB::table('synthetic_review_images')->where('verification_id', $locked->id)->delete();
        });
    }
}

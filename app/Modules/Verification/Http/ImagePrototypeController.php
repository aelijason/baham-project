<?php

namespace App\Modules\Verification\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Verification\Images\ImagePreparationException;
use App\Modules\Verification\Images\ImagePreparer;
use App\Modules\Verification\Images\ImagePrototypeGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImagePrototypeController extends Controller
{
    private function ensureTesting(): void
    {
        abort_unless(ImagePrototypeGuard::enabled(), 404);
    }

    public function form()
    {
        $this->ensureTesting();
        Gate::authorize('submit-image-prototype');

        $record = DB::table('image_verification_prototypes')->where('user_id', auth()->id())->first();

        return view('verification.prototype-form', compact('record'));
    }

    public function sample()
    {
        $this->ensureTesting();
        Gate::authorize('submit-image-prototype');

        return response(ImagePrototypeGuard::sample(), 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="baham-generated-sample.png"', 'Cache-Control' => 'private, no-store']);
    }

    public function submit(Request $request, ImagePreparer $preparer)
    {
        $this->ensureTesting();
        Gate::authorize('submit-image-prototype');
        $data = $request->validate(['method' => ['required', Rule::in(['face', 'cnic'])], 'test_acknowledgement' => ['accepted']]);
        $positions = $data['method'] === 'face' ? ['front', 'left', 'right'] : ['front', 'back'];
        $request->validate(array_fill_keys($positions, ['required', 'file', 'max:5120']));
        $prepared = [];
        foreach ($positions as $position) {
            $file = $request->file($position);
            $bytes = file_get_contents($file->getRealPath());
            if (! app()->environment('testing') && (! is_string($bytes) || ! hash_equals(ImagePrototypeGuard::sample(), $bytes))) {
                throw ValidationException::withMessages([$position => __('image_prototype.sample_only')]);
            }
            try {
                $prepared[$position] = $preparer->prepare($bytes);
            } catch (ImagePreparationException $exception) {
                throw ValidationException::withMessages([$position => __('image_prototype.invalid_image')]);
            }
        }
        $keys = [];
        try {
            foreach ($prepared as $position => $image) {
                $key = 'verification-prototype/'.Str::uuid().'.enc';
                if (! Storage::disk('local')->put($key, Crypt::encryptString(base64_encode($image->jpeg)), ['visibility' => 'private'])) {
                    throw new ImagePreparationException('Unable to store test image.');
                }
                $keys[$position] = $key;
            }
            DB::transaction(function () use ($request, $data, $keys): void {
                User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $existing = DB::table('image_verification_prototypes')->where('user_id', $request->user()->id)->lockForUpdate()->first();
                if ($existing && $existing->status !== 'removed') {
                    throw ValidationException::withMessages(['method' => 'A test submission already exists.']);
                }
                if ($existing) {
                    $id = $existing->id;
                    DB::table('image_verification_prototypes')->where('id', $id)->update(['method' => $data['method'], 'status' => 'pending', 'updated_at' => now()]);
                } else {
                    $id = DB::table('image_verification_prototypes')->insertGetId(['user_id' => $request->user()->id, 'method' => $data['method'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                }
                foreach ($keys as $position => $key) {
                    DB::table('image_verification_prototype_files')->insert(['verification_id' => $id, 'position' => $position, 'storage_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($keys as $key) {
                Storage::disk('local')->delete($key);
            }
            throw $exception;
        }

        return to_route('image-prototype.form')->with('status', __('image_prototype.submitted'));
    }

    public function queue()
    {
        $this->ensureTesting();
        Gate::authorize('review-image-prototype');
        $records = DB::table('image_verification_prototypes')->where('status', 'pending')->orderBy('id')->paginate(20);
        $files = DB::table('image_verification_prototype_files')->whereIn('verification_id', $records->pluck('id'))->get(['verification_id', 'position'])->groupBy('verification_id');

        return view('verification.prototype-queue', compact('records', 'files'));
    }

    public function image(Request $request, int $id, string $position)
    {
        $this->ensureTesting();
        Gate::authorize('review-image-prototype');
        abort_unless(in_array($position, ['front', 'left', 'right', 'back'], true), 404);
        $file = DB::table('image_verification_prototype_files')->where('verification_id', $id)->where('position', $position)->first();
        abort_if($file === null, 404);
        $encrypted = Storage::disk('local')->get($file->storage_key);
        abort_if($encrypted === null, 404);
        $jpeg = base64_decode(Crypt::decryptString($encrypted), true);
        abort_if($jpeg === false, 404);
        DB::table('image_verification_prototype_events')->insert(['verification_id' => $id, 'actor_id' => $request->user()->id, 'action' => 'view', 'position' => $position, 'occurred_at' => now()]);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function review(Request $request, int $id)
    {
        $this->ensureTesting();
        Gate::authorize('review-image-prototype');
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        DB::transaction(function () use ($request, $id, $data): void {
            $record = DB::table('image_verification_prototypes')->where('id', $id)->lockForUpdate()->first();
            abort_if($record === null, 404);
            abort_unless($record->status === 'pending', 409);
            DB::table('image_verification_prototypes')->where('id', $id)->update(['status' => $data['decision'], 'updated_at' => now()]);
            DB::table('image_verification_prototype_events')->insert(['verification_id' => $id, 'actor_id' => $request->user()->id, 'action' => $data['decision'], 'position' => null, 'occurred_at' => now()]);
        });

        return to_route('image-prototype.queue');
    }

    public function remove(Request $request)
    {
        $this->ensureTesting();
        Gate::authorize('submit-image-prototype');
        DB::transaction(function () use ($request): void {
            $record = DB::table('image_verification_prototypes')->where('user_id', $request->user()->id)->lockForUpdate()->first();
            abort_if($record === null, 404);
            $files = DB::table('image_verification_prototype_files')->where('verification_id', $record->id)->get();
            foreach ($files as $file) {
                if (Storage::disk('local')->exists($file->storage_key) && ! Storage::disk('local')->delete($file->storage_key)) {
                    throw new ImagePreparationException('Unable to remove test image.');
                }
            }
            DB::table('image_verification_prototype_files')->where('verification_id', $record->id)->delete();
            DB::table('image_verification_prototypes')->where('id', $record->id)->update(['status' => 'removed', 'updated_at' => now()]);
            DB::table('image_verification_prototype_events')->insert(['verification_id' => $record->id, 'actor_id' => $request->user()->id, 'action' => 'removed', 'position' => null, 'occurred_at' => now()]);
        });

        return to_route('image-prototype.form')->with('status', __('image_prototype.removed'));
    }
}

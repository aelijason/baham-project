<?php

namespace App\Modules\Verification\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Notifications\MemberNotifier;
use App\Modules\Verification\Images\IdentityFileCleanup;
use App\Modules\Verification\Images\ImagePreparationException;
use App\Modules\Verification\Images\ImagePreparer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class IdentityVerificationController extends Controller
{
    private const POSITIONS = ['cnic' => ['front', 'back'], 'face' => ['front', 'left', 'right']];

    private const CHECKLISTS = ['cnic' => ['sides', 'readable', 'document_visible', 'legible', 'consistent'], 'face' => ['angles', 'face_visible', 'lighting', 'same_person', 'consistent']];

    public function submit(Request $request, ImagePreparer $preparer)
    {
        Gate::authorize('submit-identity-verification');
        $data = $request->validate(['method' => ['required', Rule::in(['cnic', 'face'])], 'consent' => ['accepted']]);
        $existingSnapshot = DB::table('identity_verifications')->where('user_id', $request->user()->id)->first();
        $partial = $existingSnapshot && $existingSnapshot->status === 'resubmission' && $existingSnapshot->method === $data['method'];
        $positions = $partial ? (json_decode($existingSnapshot->requested_positions ?? 'null', true) ?: self::POSITIONS[$data['method']]) : self::POSITIONS[$data['method']];
        abort_unless(is_array($positions) && count($positions) > 0 && ! array_diff($positions, self::POSITIONS[$data['method']]) && count($positions) === count(array_unique($positions)), 409);
        $rules = [];
        foreach ($positions as $position) {
            $rules[$data['method'].'_'.$position] = ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        }
        $request->validate($rules);
        $prepared = [];
        foreach ($positions as $position) {
            try {
                $bytes = file_get_contents($request->file($data['method'].'_'.$position)->getRealPath());
                if ($bytes === false) {
                    throw new ImagePreparationException('Image could not be read.');
                }
                $prepared[$position] = $preparer->prepare($bytes);
            } catch (ImagePreparationException $exception) {
                $message = match ($exception->getMessage()) {
                    'Invalid image size.' => __('identity_verification.upload_too_large'),
                    'Unsupported image format.' => __('identity_verification.upload_invalid_type'),
                    'Image dimensions are unsupported.' => __('identity_verification.upload_dimensions'),
                    'Invalid image data.', 'Image could not be decoded.' => __('identity_verification.upload_corrupt'),
                    default => __('identity_verification.upload_processing_failed'),
                };
                throw ValidationException::withMessages([$data['method'].'_'.$position => $message]);
            }
        }
        $keys = [];
        $oldKeys = [];
        try {
            foreach ($prepared as $position => $image) {
                $key = 'identity-verification/'.$request->user()->id.'/'.Str::uuid().'.enc';
                DB::table('identity_file_cleanup')->insert(['user_id' => $request->user()->id, 'storage_key' => $key, 'not_before' => now()->addDay(), 'created_at' => now()]);
                $keys[$position] = $key;
                if (! Storage::disk('local')->put($key, Crypt::encryptString(base64_encode($image->jpeg)))) {
                    throw new ImagePreparationException('Private image storage unavailable.');
                }
            }
            DB::transaction(function () use ($request, $data, $keys, $partial, $existingSnapshot, &$oldKeys): void {
                User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $existing = DB::table('identity_verifications')->where('user_id', $request->user()->id)->lockForUpdate()->first();
                if ($existing && in_array($existing->status, ['pending', 'under_review', 'approved'], true)) {
                    throw ValidationException::withMessages(['method' => 'A pending or approved request already exists.']);
                }
                if ($partial && (! $existing || $existing->status !== 'resubmission' || $existing->method !== $data['method'] || $existing->requested_positions !== $existingSnapshot->requested_positions || $existing->submission_version !== $existingSnapshot->submission_version)) {
                    throw ValidationException::withMessages(['method' => 'Your request changed. Refresh the page and try again.']);
                }
                if ($existing) {
                    $files = DB::table('identity_verification_files')->where('verification_id', $existing->id);
                    if ($partial) {
                        $present = (clone $files)->pluck('storage_key', 'position')->all();
                        if (array_diff(self::POSITIONS[$data['method']], array_keys($present))) {
                            throw ValidationException::withMessages(['method' => 'The previous image set is incomplete. Please contact support.']);
                        }
                        foreach (array_diff(self::POSITIONS[$data['method']], array_keys($keys)) as $keptPosition) {
                            try {
                                $bytes = Crypt::decryptString(Storage::disk('local')->get($present[$keptPosition]));
                                if (base64_decode($bytes, true) === false) {
                                    throw new \RuntimeException('Invalid image data.');
                                }
                            } catch (\Throwable) {
                                throw ValidationException::withMessages(['method' => 'A previous image is unavailable. Please contact support.']);
                            }
                        }
                        $files->whereIn('position', array_keys($keys));
                    }
                    $oldKeys = (clone $files)->pluck('storage_key')->all();
                    $files->delete();
                    DB::table('identity_verifications')->where('id', $existing->id)->update([
                        'method' => $data['method'], 'status' => 'pending', 'consented_at' => now(), 'consent_version' => 'identity-review-v2', 'submitted_at' => now(),
                        'reviewed_by' => null, 'reviewed_at' => null, 'rejection_reason' => null, 'requested_positions' => null,
                        'submission_version' => $existing->submission_version + 1, 'updated_at' => now(),
                    ]);
                    $id = $existing->id;
                } else {
                    $id = DB::table('identity_verifications')->insertGetId([
                        'user_id' => $request->user()->id, 'method' => $data['method'], 'status' => 'pending',
                        'consented_at' => now(), 'consent_version' => 'identity-review-v2', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                foreach ($keys as $position => $key) {
                    DB::table('identity_verification_files')->insert(['verification_id' => $id, 'position' => $position, 'storage_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('identity_file_cleanup')->whereIn('storage_key', array_values($keys))->delete();
                foreach ($oldKeys as $key) {
                    DB::table('identity_file_cleanup')->insertOrIgnore(['user_id' => $request->user()->id, 'storage_key' => $key, 'not_before' => now(), 'created_at' => now()]);
                }
                $eventId = DB::table('identity_verification_events')->insertGetId(['verification_id' => $id, 'actor_id' => $request->user()->id, 'action' => 'submitted', 'position' => null, 'submission_version' => $existing ? $existing->submission_version + 1 : 1, 'details' => json_encode(['positions' => array_keys($keys)]), 'occurred_at' => now()]);
                DB::table('identity_verification_notifications')->insert(['user_id' => $request->user()->id, 'event_id' => $eventId, 'event_type' => 'submitted', 'email_status' => 'pending', 'created_at' => now()]);
                app(MemberNotifier::class)->record($request->user(), 'identity_submitted', 'identity:'.$eventId, (string) $id);
            });
        } catch (\Throwable $error) {
            foreach ($keys as $key) {
                try {
                    if (Storage::disk('local')->delete($key)) {
                        DB::table('identity_file_cleanup')->where('storage_key', $key)->delete();
                    }
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            if ($error instanceof ValidationException) {
                throw $error;
            }
            report($error);
            throw ValidationException::withMessages(['method' => 'Your verification request could not be saved. Please try again.']);
        }
        try {
            app(IdentityFileCleanup::class)->collect();
        } catch (\Throwable $error) {
            report($error);
        }

        return to_route('member.identity-verification');
    }

    public function queue()
    {
        Gate::authorize('review-identity-verification');
        $filters = request()->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'pending', 'under_review', 'approved', 'rejected', 'resubmission', 'revoked', 'photos_reviewed'])],
            'method' => ['nullable', Rule::in(['all', 'cnic', 'face'])],
        ]);
        $status = $filters['status'] ?? 'pending';
        $method = $filters['method'] ?? 'all';
        $query = DB::table('identity_verifications as v')->join('users as u', 'u.id', '=', 'v.user_id');
        if ($status !== 'all') {
            $query->where('v.status', $status);
        }
        if ($method !== 'all') {
            $query->where('v.method', $method);
        }
        if (! empty($filters['q'])) {
            $needle = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($where) => $where->where('u.name', 'like', $needle)->orWhere('u.email', 'like', $needle)->orWhereRaw('CAST(v.id AS CHAR) LIKE ?', [$needle]));
        }
        $records = $query->orderByRaw("CASE WHEN v.status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('v.submitted_at')->paginate(20, ['v.*', 'u.name as member_name', 'u.email as member_email'])->withQueryString();
        $counts = DB::table('identity_verifications')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->view('verification.identity-queue', compact('records', 'counts', 'status', 'method', 'filters'))->header('Cache-Control', 'private, no-store');
    }

    public function show(int $id)
    {
        Gate::authorize('review-identity-verification');
        $record = DB::table('identity_verifications as v')->join('users as u', 'u.id', '=', 'v.user_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'v.reviewed_by')
            ->where('v.id', $id)->select('v.*', 'u.name as member_name', 'u.email as member_email', 'reviewer.name as reviewer_name')->first();
        abort_if(! $record, 404);
        $files = DB::table('identity_verification_files')->where('verification_id', $id)->orderByRaw("CASE position WHEN 'front' THEN 1 WHEN 'back' THEN 2 WHEN 'left' THEN 3 WHEN 'right' THEN 4 ELSE 5 END")->get();
        $events = DB::table('identity_verification_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.verification_id', $id)->orderByDesc('e.occurred_at')->select('e.*', 'u.name as actor_name')->limit(100)->get();
        $notes = DB::table('identity_review_notes as n')->leftJoin('users as u', 'u.id', '=', 'n.author_id')
            ->where('n.verification_id', $id)->orderByDesc('n.id')->select('n.*', 'u.name as author_name')->get();
        foreach ($notes as $note) {
            $note->text = Crypt::decryptString($note->note_encrypted);
        }

        return response()->view('verification.identity-detail', compact('record', 'files', 'events', 'notes'))->header('Cache-Control', 'private, no-store');
    }

    public function image(Request $request, int $id, string $position)
    {
        Gate::authorize('review-identity-verification');
        abort_unless(in_array($position, ['front', 'back', 'left', 'right'], true), 404);
        $file = DB::table('identity_verification_files as f')->join('identity_verifications as v', 'v.id', '=', 'f.verification_id')
            ->where('f.verification_id', $id)->where('f.position', $position)->first(['f.storage_key', 'v.submission_version']);
        abort_if(! $file, 404);
        try {
            $jpeg = base64_decode(Crypt::decryptString(Storage::disk('local')->get($file->storage_key)), true);
        } catch (\Throwable) {
            abort(404);
        }
        abort_if($jpeg === false, 404);
        DB::table('identity_verification_events')->insert(['verification_id' => $id, 'actor_id' => $request->user()->id, 'action' => 'viewed', 'position' => $position, 'submission_version' => $file->submission_version, 'occurred_at' => now()]);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Content-Disposition' => 'inline; filename="identity-review.jpg"']);
    }

    public function review(Request $request, int $id)
    {
        Gate::authorize('review-identity-verification');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['under_review', 'approved', 'resubmission', 'rejected', 'revoked'])],
            'rejection_reason' => ['required_if:decision,resubmission,rejected,revoked', 'nullable', 'string', 'max:1000'],
            'requested_positions' => ['required_if:decision,resubmission', 'nullable', 'array', 'min:1', 'max:3'],
            'requested_positions.*' => ['string', 'distinct', Rule::in(['front', 'back', 'left', 'right'])],
            'checklist' => ['nullable', 'array', 'max:5'],
            'checklist.*' => ['string', 'distinct', Rule::in(array_values(array_unique(array_merge(...array_values(self::CHECKLISTS)))))],
            'private_note' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $id, $data): void {
            $record = DB::table('identity_verifications')->where('id', $id)->lockForUpdate()->first();
            abort_if(! $record, 404);
            abort_unless(in_array($record->status, $data['decision'] === 'revoked' ? ['approved'] : ($data['decision'] === 'under_review' ? ['pending'] : ['pending', 'under_review']), true), 409);
            $requested = $data['decision'] === 'resubmission' ? $data['requested_positions'] : [];
            if (array_diff($requested, self::POSITIONS[$record->method])) {
                throw ValidationException::withMessages(['requested_positions' => 'Choose image positions for the submitted method.']);
            }
            $checklist = $data['checklist'] ?? [];
            if (array_diff($checklist, self::CHECKLISTS[$record->method])) {
                throw ValidationException::withMessages(['checklist' => 'Choose checks for the submitted method.']);
            }
            if ($data['decision'] === 'approved') {
                $files = DB::table('identity_verification_files')->where('verification_id', $id)->pluck('storage_key', 'position')->all();
                if (array_diff(self::CHECKLISTS[$record->method], $checklist) || array_diff(self::POSITIONS[$record->method], array_keys($files))) {
                    throw ValidationException::withMessages(['checklist' => 'Complete all review checks and ensure all required images are available before approval.']);
                }
                foreach (self::POSITIONS[$record->method] as $position) {
                    try {
                        $bytes = Crypt::decryptString(Storage::disk('local')->get($files[$position]));
                        if (base64_decode($bytes, true) === false) {
                            throw new \RuntimeException('Invalid image data.');
                        }
                    } catch (\Throwable) {
                        throw ValidationException::withMessages(['checklist' => 'A required image is unavailable. Resolve the storage issue before approval.']);
                    }
                }
            }
            if (! empty($data['private_note'])) {
                DB::table('identity_review_notes')->insert(['verification_id' => $id, 'author_id' => $request->user()->id, 'note_encrypted' => Crypt::encryptString($data['private_note']), 'created_at' => now()]);
            }
            DB::table('identity_verifications')->where('id', $id)->update(['status' => $data['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'rejection_reason' => in_array($data['decision'], ['rejected', 'resubmission', 'revoked'], true) ? $data['rejection_reason'] : null, 'requested_positions' => $requested ? json_encode($requested) : null, 'updated_at' => now()]);
            User::query()->whereKey($record->user_id)->update(['identity_verified_at' => $data['decision'] === 'approved' ? now() : null]);
            $member = User::query()->whereKey($record->user_id)->first();
            if ($member) {
                app(ProfileSearchIndex::class)->refresh($member);
            }
            $eventId = DB::table('identity_verification_events')->insertGetId(['verification_id' => $id, 'actor_id' => $request->user()->id, 'action' => $data['decision'], 'position' => null, 'submission_version' => $record->submission_version, 'details' => json_encode(['reason' => in_array($data['decision'], ['rejected', 'resubmission', 'revoked'], true) ? $data['rejection_reason'] : null, 'positions' => $requested, 'checklist' => $checklist]), 'occurred_at' => now()]);
            DB::table('identity_verification_notifications')->insert(['user_id' => $record->user_id, 'event_id' => $eventId, 'event_type' => $data['decision'], 'email_status' => $data['decision'] === 'under_review' ? 'not_required' : 'pending', 'created_at' => now()]);
            if ($member) {
                app(MemberNotifier::class)->record($member, 'identity_'.$data['decision'], 'identity:'.$eventId, (string) $id);
            }
        });

        return to_route('identity-verification.queue')->with('status', 'Review decision saved.');
    }
}

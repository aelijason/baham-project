<?php

namespace App\Modules\Verification;

use App\Models\User;
use App\Modules\Verification\Models\SyntheticVerification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SyntheticVerificationService
{
    // A fixed marker allows automated simulation without accepting arbitrary files.
    public const FIXTURE = "BAHAM SYNTHETIC VERIFICATION FIXTURE\n";

    public function submit(User $member, string $contents, ?string $method = null): SyntheticVerification
    {
        if (! SyntheticPreview::enabled()) {
            throw new AuthorizationException;
        }
        Gate::forUser($member)->authorize('submit-synthetic-verification');
        if ($contents !== self::FIXTURE || ! in_array($method, [null, 'face', 'cnic'], true)) {
            throw ValidationException::withMessages(['fixture' => 'Only the fixed synthetic fixture is accepted.']);
        }

        $key = 'synthetic-verification/'.Str::uuid().'.txt';
        if (! Storage::disk('local')->put($key, $contents, ['visibility' => 'private'])) {
            throw new \RuntimeException('Unable to store synthetic fixture.');
        }

        try {
            $oldKey = null;
            $record = DB::transaction(function () use ($member, $key, $method, &$oldKey) {
                User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();
                $record = SyntheticVerification::query()->where('user_id', $member->id)->first() ?? new SyntheticVerification;
                $record->user_id = $member->id;
                Gate::forUser($member)->authorize('submit-synthetic-verification', [$record]);
                if ($record->exists && ! in_array($record->status, ['rejected', 'cancelled'], true)) {
                    throw ValidationException::withMessages(['status' => 'Only rejected or restarted test requests can be resubmitted.']);
                }
                if ($record->exists && DB::table('synthetic_review_images')->where('verification_id', $record->id)->exists()) {
                    throw ValidationException::withMessages(['status' => 'Remove the previous test images before resubmitting.']);
                }
                $oldKey = $record->fixture_key;
                $record->status = 'pending';
                $record->method = $method;
                $record->fixture_key = $key;
                $record->reviewer_id = null;
                $record->reviewed_at = null;
                $record->save();

                return $record;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($key);
            throw $exception;
        }
        if ($oldKey !== null) {
            Storage::disk('local')->delete($oldKey);
        }

        return $record;
    }

    public function restart(User $member): void
    {
        if (! SyntheticPreview::enabled()) {
            throw new AuthorizationException;
        }
        DB::transaction(function () use ($member): void {
            $record = SyntheticVerification::query()->where('user_id', $member->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($member)->authorize('submit-synthetic-verification', [$record]);
            if ($record->status !== 'pending') {
                throw ValidationException::withMessages(['status' => __('synthetic.restart_pending_only')]);
            }
            $record->status = 'cancelled';
            $record->save();
        });
    }

    public function review(User $reviewer, SyntheticVerification $record, string $decision): SyntheticVerification
    {
        if (! SyntheticPreview::enabled()) {
            throw new AuthorizationException;
        }
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid synthetic review decision.']);
        }

        return DB::transaction(function () use ($reviewer, $record, $decision) {
            $record = SyntheticVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($reviewer)->authorize('review-synthetic-verification', [$record]);
            if ($record->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending submissions can be reviewed.']);
            }
            $record->status = $decision;
            $record->reviewer_id = $reviewer->id;
            $record->reviewed_at = now();
            $record->save();
            DB::table('synthetic_review_events')->insert([
                'verification_id' => $record->id,
                'reviewer_id' => $reviewer->id,
                'decision' => $decision,
                'occurred_at' => $record->reviewed_at,
            ]);

            return $record;
        });
    }
}

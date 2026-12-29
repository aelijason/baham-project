<?php

namespace App\Modules\Billing;

use App\Modules\Verification\Images\ImagePreparationException;
use App\Modules\Verification\Images\ImagePreparer;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Payment proofs are encrypted on the private disk. Images are decoded and re-encoded (removing metadata);
 * PDFs cannot be sanitised that way, so they are type-checked, stored encrypted and only served as downloads.
 */
final class ProofStorage
{
    public function __construct(private readonly ImagePreparer $preparer) {}

    /** @return array{key: string, type: string, bytes: int} */
    public function store(UploadedFile $file, int $orderId): array
    {
        $bytes = @file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '' || strlen($bytes) > (int) config('payments.proof_max_kilobytes') * 1024) {
            throw ValidationException::withMessages(['proof' => __('member_payments.proof_invalid')]);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($mime === 'application/pdf') {
            if (! str_starts_with($bytes, '%PDF-')) {
                throw ValidationException::withMessages(['proof' => __('member_payments.proof_invalid')]);
            }
            $type = 'pdf';
            $payload = $bytes;
        } elseif (in_array($mime, ['image/jpeg', 'image/png'], true)) {
            try {
                $payload = $this->preparer->prepare($bytes)->jpeg;
            } catch (ImagePreparationException) {
                throw ValidationException::withMessages(['proof' => __('member_payments.proof_invalid')]);
            }
            $type = 'jpeg';
        } else {
            throw ValidationException::withMessages(['proof' => __('member_payments.proof_invalid')]);
        }
        $key = 'payment-proofs/'.$orderId.'/'.Str::uuid().'.enc';
        if (! Storage::disk('local')->put($key, Crypt::encryptString(base64_encode($payload)))) {
            throw ValidationException::withMessages(['proof' => __('member_payments.save_failed')]);
        }

        return ['key' => $key, 'type' => $type, 'bytes' => strlen($payload)];
    }

    public function read(string $key): ?string
    {
        try {
            $decoded = base64_decode(Crypt::decryptString(Storage::disk('local')->get($key)), true);
        } catch (\Throwable) {
            return null;
        }

        return $decoded === false ? null : $decoded;
    }

    public function delete(string $key): void
    {
        try {
            Storage::disk('local')->delete($key);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    /** Private, non-cacheable response; PDFs are always downloaded, never rendered in the browser. */
    public function response(object $submission, string $reference)
    {
        $payload = $this->read($submission->proof_key);
        abort_if($payload === null, 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"];
        if ($submission->proof_type === 'pdf') {
            return response($payload, 200, $headers + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$reference.'-proof-'.$submission->attempt.'.pdf"']);
        }

        return response($payload, 200, $headers + ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="'.$reference.'-proof-'.$submission->attempt.'.jpg"']);
    }
}

<?php

namespace App\Modules\Verification\Images;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EncryptedQuarantine
{
    public function store(PreparedImage $image): string
    {
        // Defense in depth: no route calls this adapter and it is limited to isolated tests.
        if (! app()->environment('testing')) {
            throw new ImagePreparationException('Image quarantine is unavailable.');
        }
        $key = 'verification-quarantine/'.Str::uuid().'.enc';
        $encrypted = Crypt::encryptString(base64_encode($image->jpeg));
        if (! Storage::disk('local')->put($key, $encrypted, ['visibility' => 'private'])) {
            throw new ImagePreparationException('Image could not be stored.');
        }

        return $key;
    }
}

<?php

namespace App\Modules\Verification\Images;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class IdentityFileCleanup
{
    public function collect(int $limit = 100): int
    {
        $cleaned = 0;
        $entries = DB::table('identity_file_cleanup')->where('not_before', '<=', now())->orderBy('id')->limit($limit)->get();
        foreach ($entries as $entry) {
            $identityFile = preg_match('#\Aidentity-verification/[0-9]+/[0-9a-f-]+\.enc\z#D', $entry->storage_key);
            $adminPhoto = preg_match('#\Aadmin-photos/[0-9]+/[0-9a-f-]+\.enc\z#D', $entry->storage_key);
            if (! $identityFile && ! $adminPhoto) {
                report(new \RuntimeException('Invalid identity cleanup entry.'));

                continue;
            }
            if (($identityFile && DB::table('identity_verification_files')->where('storage_key', $entry->storage_key)->exists())
                || ($adminPhoto && DB::table('admin_photos')->where('storage_key', $entry->storage_key)->exists())) {
                DB::table('identity_file_cleanup')->where('id', $entry->id)->delete();

                continue;
            }
            try {
                if (Storage::disk('local')->exists($entry->storage_key) && ! Storage::disk('local')->delete($entry->storage_key)) {
                    continue;
                }
                DB::table('identity_file_cleanup')->where('id', $entry->id)->delete();
                $cleaned++;
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return $cleaned;
    }
}

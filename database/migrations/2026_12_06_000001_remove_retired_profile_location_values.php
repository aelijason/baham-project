<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Owner-requested removal of these three fields only; other encrypted details stay intact.
        DB::table('member_profile_details')->select('id')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row): void {
                    $record = DB::table('member_profile_details')->where('id', $row->id)->lockForUpdate()->first();
                    if (! $record || ! $record->data) {
                        return;
                    }
                    $data = json_decode(Crypt::decryptString($record->data), true, 512, JSON_THROW_ON_ERROR);
                    $changed = false;
                    foreach (['native_country', 'hometown', 'raised_overseas'] as $field) {
                        if (isset($data['location']) && array_key_exists($field, $data['location'])) {
                            unset($data['location'][$field]);
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        DB::table('member_profile_details')->where('id', $row->id)->update([
                            'data' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
                        ]);
                    }
                });
            }
        });
    }

    public function down(): void
    {
        // Removed personal values cannot be reconstructed or replaced with invented data.
    }
};

<?php

namespace App\Models;

use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\AdminPhoto;
use App\Modules\Identity\Support\EmailVerificationCodes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'birth_date', 'adult_declared_at', 'preview_consent_at', 'contact_phone', 'candidate_role', 'profile_created_for', 'registration_notices_acknowledged_at', 'registration_notice_version', 'member_security_version', 'member_deactivated_at', 'identity_verified_at'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => 'member',
        'locale' => 'en',
    ];

    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged(['role', 'email_verified_at', 'birth_date', 'adult_declared_at', 'member_deactivated_at', 'suspended_at'])) {
                app(ProfileSearchIndex::class)->refresh($user);
            }
        });
        static::deleting(function (User $user): void {
            $identityKeys = DB::table('identity_verification_files')->whereIn('verification_id', function ($query) use ($user): void {
                $query->select('id')->from('identity_verifications')->where('user_id', $user->id);
            })->pluck('storage_key');
            $photoKeys = DB::table('member_profile_photos')->where('user_id', $user->id)->pluck('storage_key');
            $cleanupKeys = DB::table('identity_file_cleanup')->where('user_id', $user->id)->pluck('storage_key');
            $adminPhotoKeys = DB::table('admin_photos')->where('user_id', $user->id)->pluck('storage_key');
            $keys = $identityKeys->merge($photoKeys)->merge($cleanupKeys)->merge($adminPhotoKeys)->unique();
            foreach ($keys as $key) {
                if (Storage::disk('local')->exists($key) && ! Storage::disk('local')->delete($key)) {
                    throw new \RuntimeException('Private identity data could not be removed for account deletion.');
                }
            }
            DB::table('identity_file_cleanup')->where('user_id', $user->id)->delete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'member_deactivated_at' => 'datetime',
            'identity_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'encrypted',
            'contact_phone' => 'encrypted',
            'candidate_role' => 'encrypted',
            'registration_notices_acknowledged_at' => 'datetime',
            'adult_declared_at' => 'datetime',
            'preview_consent_at' => 'datetime',
        ];
    }

    public function preferredLocale(): string
    {
        return in_array($this->locale, ['en', 'ur'], true) ? $this->locale : 'en';
    }

    public function adminPhoto(): HasOne
    {
        return $this->hasOne(AdminPhoto::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationCodes::class)->send($this);
    }
}

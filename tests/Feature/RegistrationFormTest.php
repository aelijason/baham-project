<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Notifications\EmailVerificationCode;
use App\Modules\Identity\Support\RegistrationOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationFormTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'profile_created_for' => 'myself',
            'candidate_role' => 'bride',
            'name' => 'Synthetic candidate',
            'email' => 'manager@example.test',
            'birth_date' => now('Asia/Karachi')->subYears(21)->toDateString(),
            'password' => 'Synthetic-password-123',
            'password_confirmation' => 'Synthetic-password-123',
            'adult_declaration' => '1',
            'registration_notices' => '1',
        ], $overrides);
    }

    public static function relationships(): array
    {
        return array_combine(RegistrationOptions::PROFILE_FOR, array_map(fn ($value) => [$value], RegistrationOptions::PROFILE_FOR));
    }

    #[DataProvider('relationships')]
    public function test_each_relationship_is_saved_without_identity_or_privilege_approval(string $relationship): void
    {
        Notification::fake();
        $this->post('/register', $this->registration(['profile_created_for' => $relationship, 'role' => 'admin', 'email_verified_at' => now()]))
            ->assertRedirect(route('verification.notice'));
        $user = User::sole();
        $this->assertSame($relationship, $user->profile_created_for);
        $this->assertSame('bride', $user->candidate_role);
        $this->assertSame(Role::Member, $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(RegistrationOptions::NOTICE_VERSION, $user->registration_notice_version);
        $this->assertNotNull($user->registration_notices_acknowledged_at);
        $this->assertNotSame('bride', DB::table('users')->value('candidate_role'));
        $this->assertArrayNotHasKey('candidate_role', $user->toArray());
        Notification::assertSentTo($user, EmailVerificationCode::class);
        $this->get('/member')->assertRedirect(route('verification.notice'));
        $this->get('/admin')->assertForbidden();
    }

    public static function invalidFields(): array
    {
        return [
            ['profile_created_for', 'staff'], ['profile_created_for', null], ['profile_created_for', ['son']],
            ['candidate_role', 'administrator'], ['candidate_role', null], ['candidate_role', ['groom']],
            ['registration_notices', '0'], ['phone_country', 'ZZ'], ['phone_country', ['PK']],
            ['contact_phone', '0000000000'], ['contact_phone', '+92 123'], ['contact_phone', 'abc'],
            ['contact_phone', ['+923000000000']],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_choices_notices_and_numbers_cannot_create_an_account(string $field, mixed $value): void
    {
        Notification::fake();
        $this->post('/register', $this->registration([$field => $value]))->assertSessionHasErrors($field);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public static function phoneCountries(): array
    {
        return [['PK'], ['GB'], ['US'], ['AE'], ['SA']];
    }

    #[DataProvider('phoneCountries')]
    public function test_national_phone_input_is_normalized_and_encrypted_on_the_server(string $country): void
    {
        Notification::fake();
        $phones = PhoneNumberUtil::getInstance();
        $example = $phones->getExampleNumberForType($country, PhoneNumberType::MOBILE);
        $national = $phones->format($example, PhoneNumberFormat::NATIONAL);
        $e164 = $phones->format($example, PhoneNumberFormat::E164);
        $this->post('/register', $this->registration(['contact_phone' => $national, 'phone_country' => strtolower($country)]))
            ->assertRedirect(route('verification.notice'));
        $this->assertSame($e164, User::sole()->contact_phone);
        $this->assertNotSame($e164, DB::table('users')->value('contact_phone'));
    }

    public function test_underage_family_candidate_is_rejected_and_old_choices_are_restored(): void
    {
        Notification::fake();
        $this->from('/register')->post('/register', $this->registration([
            'profile_created_for' => 'daughter',
            'birth_date' => now('Asia/Karachi')->subYears(17)->toDateString(),
        ]))->assertSessionHasErrors('birth_date');
        $this->assertSame('daughter', session()->getOldInput('profile_created_for'));
        $this->assertSame('bride', session()->getOldInput('candidate_role'));
        $this->assertFalse(session()->hasOldInput('password'));
        $this->assertFalse(session()->hasOldInput('birth_date'));
        $this->assertDatabaseCount('users', 0);
    }
}

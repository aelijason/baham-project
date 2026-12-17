<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticCreditLedger;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticCreditLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $values = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $values));
    }

    public function test_fixture_balance_is_scoped_idempotent_and_never_negative(): void
    {
        $user = $this->member();
        $other = $this->member();
        $ledger = app(SyntheticCreditLedger::class);
        $key = (string) Str::uuid();
        $this->assertSame(10, $ledger->record($user, 10, $key));
        $this->assertSame(10, $ledger->record($user, 10, strtoupper($key)));
        $this->assertSame(0, $ledger->balance($other));
        $this->assertSame(3, $ledger->record($user, -7, (string) Str::uuid()));
        foreach ([[-4, (string) Str::uuid()], [9, $key]] as [$amount, $attempt]) {
            try {
                $ledger->record($user, $amount, $attempt);
                $this->fail('Invalid fixture transaction accepted.');
            } catch (DomainException) {
                $this->assertSame(3, $ledger->balance($user));
            }
        }
        $this->assertDatabaseCount('synthetic_credit_entries', 2);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_validation_and_authorization_fail_closed(): void
    {
        $ledger = app(SyntheticCreditLedger::class);
        $user = $this->member();
        foreach ([[0, (string) Str::uuid()], [1, 'bad'], [1000001, (string) Str::uuid()]] as [$amount, $key]) {
            try {
                $ledger->record($user, $amount, $key);
                $this->fail('Invalid fixture accepted.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('synthetic_credit_entries', 0);
            }
        }
        foreach ([$this->member(['role' => Role::Agent]), $this->member(['email' => 'real@gmail.com']), $this->member(['email_verified_at' => null])] as $other) {
            try {
                $ledger->record($other, 1, (string) Str::uuid());
                $this->fail('Unauthorized actor accepted.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->app->instance('env', 'local');
        try {
            $ledger->record($user, 1, (string) Str::uuid());
            $this->fail('Local ledger accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

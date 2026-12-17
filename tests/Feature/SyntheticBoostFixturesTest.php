<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticBoostFixtures;
use App\Modules\Payments\SyntheticCreditLedger;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticBoostFixturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_fixture_configuration_and_roles_fail_closed(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $boost = app(SyntheticBoostFixtures::class);
        foreach ([[0, 5], [3, 0], [-1, 5], [3, 525601], ['3', 5], [3, '5']] as [$cost, $minutes]) {
            config(['synthetic_boost.fixture_cost' => $cost, 'synthetic_boost.fixture_minutes' => $minutes]);
            try {
                $boost->create($user, (string) Str::uuid());
                $this->fail('Invalid test configuration accepted.');
            } catch (HttpException $e) {
                $this->assertSame(503, $e->getStatusCode());
            }
        }
        $agent = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Agent]);
        try {
            $boost->create($agent, (string) Str::uuid());
            $this->fail('Non-member accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('synthetic_credit_entries', 0);
        $this->assertDatabaseCount('synthetic_boosts', 0);
    }

    public function test_boost_is_transactional_idempotent_scoped_and_expires(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $other = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $ledger = app(SyntheticCreditLedger::class);
        $boost = app(SyntheticBoostFixtures::class);
        $ledger->record($user, 10, (string) Str::uuid());
        config(['synthetic_boost.fixture_cost' => 3, 'synthetic_boost.fixture_minutes' => 5]);
        $key = (string) Str::uuid();
        $id = $boost->create($user, $key);
        $this->assertSame(7, $ledger->balance($user));
        $this->assertTrue($boost->active($user, $id));
        $this->assertFalse($boost->active($other, $id));
        config(['synthetic_boost.fixture_cost' => 9]);
        $this->assertSame($id, $boost->create($user, strtoupper($key)));
        $this->assertSame(7, $ledger->balance($user));
        $this->travel(5)->minutes();
        $this->assertFalse($boost->active($user, $id));
        $this->assertDatabaseCount('synthetic_boosts', 1);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }

    public function test_missing_configuration_insufficient_credit_key_reuse_and_failure_are_safe(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $ledger = app(SyntheticCreditLedger::class);
        $boost = app(SyntheticBoostFixtures::class);
        try {
            $boost->create($user, (string) Str::uuid());
            $this->fail('Missing configuration accepted.');
        } catch (HttpException $e) {
            $this->assertSame(503, $e->getStatusCode());
        }
        config(['synthetic_boost.fixture_cost' => 3, 'synthetic_boost.fixture_minutes' => 5]);
        try {
            $boost->create($user, (string) Str::uuid());
            $this->fail('Insufficient credits accepted.');
        } catch (DomainException) {
            $this->assertSame(0, $ledger->balance($user));
        }
        $key = (string) Str::uuid();
        $ledger->record($user, 10, $key);
        try {
            $boost->create($user, $key);
            $this->fail('Unrelated ledger key reused.');
        } catch (DomainException) {
            $this->assertSame(10, $ledger->balance($user));
        }
        DB::unprepared("CREATE TRIGGER reject_fixture_boost BEFORE INSERT ON synthetic_boosts BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $boost->create($user, (string) Str::uuid());
            $this->fail('Insert should fail.');
        } catch (QueryException) {
            $this->assertSame(10, $ledger->balance($user));
            $this->assertDatabaseCount('synthetic_credit_entries', 1);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_fixture_boost');
        }
        $this->app->instance('env', 'local');
        try {
            $boost->create($user, (string) Str::uuid());
            $this->fail('Local boost accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\Contracts\SandboxPaymentProvider;
use App\Modules\Payments\SyntheticOrderFixtures;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticPaymentsFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $changes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $changes));
    }

    private function matchFor(User $user): int
    {
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();

        return DB::table('synthetic_matches')->where('user_id', $user->id)->value('id');
    }

    public function test_fixture_order_is_validated_scoped_and_provider_cannot_charge(): void
    {
        $user = $this->member();
        $match = $this->matchFor($user);
        $id = app(SyntheticOrderFixtures::class)->create($user, $match, 1234, 'TST', (string) Str::uuid());
        $this->assertDatabaseHas('synthetic_payment_orders', ['id' => $id, 'user_id' => $user->id, 'amount_minor' => 1234, 'currency' => 'TST', 'fixture_state' => 'fixture_only']);
        try {
            app(SandboxPaymentProvider::class)->initiate($id);
            $this->fail('A disabled provider cannot initiate a payment.');
        } catch (LogicException $exception) {
            $this->assertSame('No payment sandbox provider is configured.', $exception->getMessage());
        }
        $this->assertDatabaseCount('synthetic_payment_records', 0);
        $this->assertDatabaseCount('synthetic_refund_records', 0);
        $this->assertDatabaseCount('synthetic_chat_payment_fixtures', 0);
        $this->get('/member/test-conversations/'.$match)->assertForbidden();
    }

    public function test_validation_and_actor_environment_boundaries_fail_closed(): void
    {
        $user = $this->member();
        $match = $this->matchFor($user);
        foreach ([[0, 'TST', (string) Str::uuid()], [1, 'bad', (string) Str::uuid()], [1, 'TST', 'bad-key'], [1.5, 'TST', (string) Str::uuid()]] as [$amount, $currency, $key]) {
            try {
                app(SyntheticOrderFixtures::class)->create($user, $match, $amount, $currency, $key);
                $this->fail('Invalid fixture data accepted.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        foreach ([$this->member(), $this->member(['role' => Role::Agent]), $this->member(['email' => 'real@gmail.com'])] as $other) {
            try {
                app(SyntheticOrderFixtures::class)->create($other, $match, 1, 'TST', (string) Str::uuid());
                $this->fail('Unauthorized actor accepted.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->app->instance('env', 'local');
        try {
            app(SyntheticOrderFixtures::class)->create($user, $match, 1, 'TST', (string) Str::uuid());
            $this->fail('Local environment must be closed.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('synthetic_payment_orders', 0);
    }

    public function test_duplicate_idempotency_key_is_rejected_by_database(): void
    {
        $user = $this->member();
        $match = $this->matchFor($user);
        $key = (string) Str::uuid();
        app(SyntheticOrderFixtures::class)->create($user, $match, 1, 'TST', $key);
        try {
            app(SyntheticOrderFixtures::class)->create($user, $match, 1, 'TST', $key);
            $this->fail('Duplicate key was accepted.');
        } catch (QueryException) {
            $this->assertDatabaseCount('synthetic_payment_orders', 1);
        }
    }

    public function test_blocked_or_cancelled_fixture_match_cannot_create_order(): void
    {
        $user = $this->member();
        $match = $this->matchFor($user);
        $fixture = DB::table('synthetic_matches')->where('id', $match)->value('fixture_id');
        DB::table('synthetic_account_blocks')->insert(['user_id' => $user->id, 'fixture_id' => $fixture, 'created_at' => now()]);
        try {
            app(SyntheticOrderFixtures::class)->create($user, $match, 1, 'TST', (string) Str::uuid());
            $this->fail('Blocked example accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        DB::table('synthetic_account_blocks')->where('user_id', $user->id)->delete();
        DB::table('synthetic_match_requests')->where('user_id', $user->id)->update(['status' => 'cancelled']);
        try {
            app(SyntheticOrderFixtures::class)->create($user, $match, 1, 'TST', (string) Str::uuid());
            $this->fail('Cancelled example accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('synthetic_payment_orders', 0);
    }
}

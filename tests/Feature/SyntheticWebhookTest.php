<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Payments\Contracts\SandboxWebhookVerifier;
use App\Modules\Payments\SyntheticOrderFixtures;
use App\Modules\Payments\SyntheticWebhookProcessor;
use App\Modules\Payments\VerifiedSyntheticPaymentEvent;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function order(): int
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $match = DB::table('synthetic_matches')->where('user_id', $user->id)->value('id');

        return app(SyntheticOrderFixtures::class)->create($user, $match, 1234, 'TST', (string) Str::uuid());
    }

    private function processor(VerifiedSyntheticPaymentEvent $event): SyntheticWebhookProcessor
    {
        return new SyntheticWebhookProcessor(new class($event) implements SandboxWebhookVerifier
        {
            public function __construct(private VerifiedSyntheticPaymentEvent $event) {}

            public function verify(string $payload, string $signature): VerifiedSyntheticPaymentEvent
            {
                if ($signature !== 'valid-fixture') {
                    throw new DomainException('Invalid synthetic signature.');
                }

                return $this->event;
            }
        });
    }

    public function test_simulated_events_are_idempotent_and_do_not_grant_chat(): void
    {
        $order = $this->order();
        $key = (string) Str::uuid();
        $processor = $this->processor(new VerifiedSyntheticPaymentEvent($key, $order, 1234, 'TST'));
        $this->assertSame('processed', $processor->process('fixture', 'valid-fixture'));
        $this->assertSame('duplicate', $processor->process('fixture', 'valid-fixture'));
        $this->assertSame('duplicate', $this->processor(new VerifiedSyntheticPaymentEvent(strtoupper($key), $order, 1234, 'TST'))->process('fixture', 'valid-fixture'));
        $this->assertSame('already_processed', $this->processor(new VerifiedSyntheticPaymentEvent((string) Str::uuid(), $order, 1234, 'TST'))->process('fixture', 'valid-fixture'));
        $this->assertDatabaseCount('synthetic_payment_records', 1);
        $this->assertDatabaseCount('synthetic_webhook_events', 2);
        $this->assertDatabaseCount('synthetic_chat_payment_fixtures', 0);
        $other = $this->order();
        try {
            $this->processor(new VerifiedSyntheticPaymentEvent($key, $other, 1234, 'TST'))->process('fixture', 'valid-fixture');
            $this->fail('Conflicting event accepted.');
        } catch (DomainException) {
            $this->assertDatabaseCount('synthetic_payment_records', 1);
        }
    }

    public function test_failure_to_insert_payment_rolls_back_event_and_order(): void
    {
        $order = $this->order();
        DB::unprepared("CREATE TRIGGER reject_fixture_payment BEFORE INSERT ON synthetic_payment_records BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->processor(new VerifiedSyntheticPaymentEvent((string) Str::uuid(), $order, 1234, 'TST'))->process('fixture', 'valid-fixture');
            $this->fail('The payment insert should fail.');
        } catch (QueryException) {
            $this->assertDatabaseCount('synthetic_webhook_events', 0);
            $this->assertDatabaseCount('synthetic_payment_records', 0);
            $this->assertDatabaseHas('synthetic_payment_orders', ['id' => $order, 'fixture_state' => 'fixture_only']);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_fixture_payment');
        }
    }

    public function test_invalid_events_do_not_modify_orders(): void
    {
        $order = $this->order();
        foreach ([
            [new VerifiedSyntheticPaymentEvent((string) Str::uuid(), $order, 1234, 'TST'), 'invalid'],
            [new VerifiedSyntheticPaymentEvent((string) Str::uuid(), $order, 1235, 'TST'), 'valid-fixture'],
            [new VerifiedSyntheticPaymentEvent((string) Str::uuid(), $order, 1234, 'BAD'), 'valid-fixture'],
            [new VerifiedSyntheticPaymentEvent('bad', $order, 1234, 'TST'), 'valid-fixture'],
            [new VerifiedSyntheticPaymentEvent((string) Str::uuid(), 99999, 1234, 'TST'), 'valid-fixture'],
        ] as [$event, $signature]) {
            try {
                $this->processor($event)->process('fixture', $signature);
                $this->fail('Invalid event accepted.');
            } catch (DomainException|ValidationException) {
                $this->assertDatabaseCount('synthetic_payment_records', 0);
                $this->assertDatabaseCount('synthetic_webhook_events', 0);
            }
        }
        $this->assertDatabaseHas('synthetic_payment_orders', ['id' => $order, 'fixture_state' => 'fixture_only']);
    }

    public function test_default_verifier_and_non_test_environment_fail_closed(): void
    {
        try {
            app(SyntheticWebhookProcessor::class)->process('fixture', 'anything');
            $this->fail('Disabled verifier accepted an event.');
        } catch (LogicException $exception) {
            $this->assertSame('No webhook verifier is configured.', $exception->getMessage());
        }
        $processor = $this->processor(new VerifiedSyntheticPaymentEvent((string) Str::uuid(), 1, 1, 'TST'));
        $this->app->instance('env', 'local');
        try {
            $processor->process('fixture', 'valid-fixture');
            $this->fail('Local processing accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

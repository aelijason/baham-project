<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Payments\SyntheticBankTransferReview;
use App\Modules\Payments\SyntheticOrderFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticBankTransferReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $attributes));
    }

    private function order(User $user): int
    {
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $match = DB::table('synthetic_matches')->where('user_id', $user->id)->value('id');

        return app(SyntheticOrderFixtures::class)->create($user, $match, 1234, 'TST', (string) Str::uuid());
    }

    public function test_reference_and_admin_review_are_audited_without_payment_or_chat_access(): void
    {
        $member = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $order = $this->order($member);
        $service = app(SyntheticBankTransferReview::class);
        $reference = $service->reference($member, $order);
        $this->assertTrue(Str::isUuid($reference));
        $this->assertSame($reference, $service->reference($member, $order));
        $this->assertSame('fixture_mismatch', $service->review($admin, $reference, 1235, 'TST'));
        $this->assertSame('fixture_mismatch', $service->review($admin, $reference, 1234, 'BAD'));
        $this->assertSame('fixture_match', $service->review($admin, strtoupper($reference), 1234, 'TST'));
        $this->assertDatabaseCount('synthetic_bank_transfer_references', 1);
        $this->assertDatabaseCount('synthetic_bank_transfer_reviews', 3);
        $this->assertDatabaseHas('synthetic_bank_transfer_reviews', ['reviewer_id' => $admin->id, 'outcome' => 'fixture_match']);
        $this->assertDatabaseCount('synthetic_payment_records', 0);
        $this->assertDatabaseCount('synthetic_chat_payment_fixtures', 0);
        $this->assertDatabaseHas('synthetic_payment_orders', ['id' => $order, 'fixture_state' => 'fixture_only']);
    }

    public function test_ownership_role_validation_and_environment_are_enforced(): void
    {
        $member = $this->user();
        $other = $this->user();
        $admin = $this->user(['role' => Role::Admin]);
        $order = $this->order($member);
        $service = app(SyntheticBankTransferReview::class);
        $reference = $service->reference($member, $order);
        foreach ([$other, $this->user(['role' => Role::Agent]), $this->user(['role' => Role::Admin, 'email_verified_at' => null]), $this->user(['role' => Role::Admin, 'email' => 'real@example.com'])] as $unauthorized) {
            try {
                $service->review($unauthorized, $reference, 1234, 'TST');
                $this->fail('Unauthorized reviewer accepted.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        try {
            $service->reference($other, $order);
            $this->fail('Foreign order accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $service->review($admin, 'bad-reference', 1234, 'TST');
            $this->fail('Invalid reference accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('synthetic_bank_transfer_reviews', 0);
        }
        $this->app->instance('env', 'local');
        try {
            $service->review($admin, $reference, 1234, 'TST');
            $this->fail('Local review accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

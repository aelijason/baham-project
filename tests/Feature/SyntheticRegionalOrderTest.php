<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Payments\SyntheticRegionalOrderFixtures;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticRegionalOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_is_unchanged_when_test_price_changes_and_retries_are_idempotent(): void
    {
        $user = User::factory()->create(['email' => Str::uuid().'@example.test']);
        DB::table('synthetic_regional_prices')->insert(['region' => 'example_a', 'currency' => 'XTS', 'amount_minor' => 1200, 'created_at' => now(), 'updated_at' => now()]);
        $service = app(SyntheticRegionalOrderFixtures::class);
        $key = (string) Str::uuid();
        $id = $service->create($user, 'example_a', 'XTS', $key);
        DB::table('synthetic_regional_prices')->where('region', 'example_a')->update(['amount_minor' => 1500, 'currency' => 'ZZZ']);
        $this->assertSame($id, $service->create($user, 'example_a', 'XTS', strtoupper($key)));
        $this->assertDatabaseHas('synthetic_regional_order_snapshots', ['id' => $id, 'currency' => 'XTS', 'amount_minor' => 1200]);
        $new = $service->create($user, 'example_a', 'ZZZ', (string) Str::uuid());
        $this->assertDatabaseHas('synthetic_regional_order_snapshots', ['id' => $new, 'currency' => 'ZZZ', 'amount_minor' => 1500]);
        foreach ([['example_a', 'XTS', (string) Str::uuid()], ['example_a', 'ZZZ', $key], ['example_b', 'XTS', (string) Str::uuid()]] as [$region, $currency, $attempt]) {
            try {
                $service->create($user, $region, $currency, $attempt);
                $this->fail('Mismatched fixture accepted.');
            } catch (DomainException) {
                $this->assertDatabaseCount('synthetic_regional_order_snapshots', 2);
            }
        }
        $this->assertDatabaseCount('synthetic_payment_orders', 0);
        $this->app->instance('env', 'local');
        try {
            $service->create($user, 'example_a', 'ZZZ', (string) Str::uuid());
            $this->fail('Local order accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

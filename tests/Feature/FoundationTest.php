<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_synthetic_seeds_are_repeatable_and_accounts_are_unverified(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 3);
        foreach (User::all() as $user) {
            $this->assertStringEndsWith('@example.test', $user->email);
            $this->assertNull($user->email_verified_at);
            $this->assertNotSame('password', $user->password);
        }
    }

    public function test_synthetic_seeds_refuse_production(): void
    {
        $this->app->instance('env', 'production');

        try {
            (new DatabaseSeeder)->run();
            $this->fail('Production seeding should be refused.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic seeds are limited to local and testing environments.', $exception->getMessage());
            $this->assertDatabaseCount('users', 0);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_health_route_boots(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_database_queue_worker_processes_a_synthetic_job(): void
    {
        Queue::connection('database')->push(new SyntheticQueueProbe);
        $this->assertDatabaseCount('jobs', 1);

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--once' => true,
            '--tries' => 1,
        ])->assertSuccessful();

        $this->assertTrue(Cache::get('synthetic-queue-probe'));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }
}

class SyntheticQueueProbe implements ShouldQueue
{
    public function handle(): void
    {
        Cache::put('synthetic-queue-probe', true);
    }
}

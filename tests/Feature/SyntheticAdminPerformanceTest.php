<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticAdminPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_paginated_synthetic_accounts_have_bounded_query_count_under_repeated_requests(): void
    {
        $admin = User::factory()->create(['email' => Str::uuid().'@example.test', 'role' => Role::Admin]);
        User::factory()->count(50)->sequence(fn () => ['email' => Str::uuid().'@example.test'])->create();
        $this->actingAs($admin);
        for ($i = 0; $i < 15; $i++) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/admin/test-overview/accounts')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertLessThanOrEqual(10, $queries);
        }
    }
}

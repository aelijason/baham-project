<?php

namespace Tests\Feature;

use App\Modules\Discovery\SyntheticEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticDiscoveryEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $changes = []): int
    {
        return DB::table('discovery_fixtures')->insertGetId(array_merge([
            'display_name' => 'Synthetic member', 'age' => 28, 'gender' => 'B', 'preferred_gender' => 'A',
            'age_min' => 18, 'age_max' => 40, 'visible' => true, 'approved_fixture' => true, 'active' => true,
        ], $changes));
    }

    public function test_eligibility_is_reciprocal_and_excludes_unsafe_fixtures_and_both_block_directions(): void
    {
        $viewer = $this->fixture(['gender' => 'A', 'preferred_gender' => 'B']);
        $eligible = $this->fixture();
        $this->fixture(['age' => 17]);
        $this->fixture(['age' => 41]);
        $this->fixture(['age_min' => 29]);
        $this->fixture(['age_max' => 27]);
        $this->fixture(['gender' => 'C']);
        $this->fixture(['preferred_gender' => 'C']);
        $this->fixture(['visible' => false]);
        $this->fixture(['active' => false]);
        $this->fixture(['approved_fixture' => false]);
        $this->fixture(['age_min' => 17]);
        $outgoing = $this->fixture();
        $incoming = $this->fixture();
        DB::table('discovery_fixture_blocks')->insert([
            ['blocker_id' => $viewer, 'blocked_id' => $outgoing],
            ['blocker_id' => $incoming, 'blocked_id' => $viewer],
        ]);
        $result = app(SyntheticEligibility::class)->candidates($viewer);
        $this->assertSame([$eligible], $result->pluck('id')->all());
        $this->assertSame(['id', 'display_name', 'age'], array_keys((array) $result->first()));
    }

    public function test_unqualified_viewer_cannot_discover_and_real_preview_is_disabled_in_production(): void
    {
        $viewer = $this->fixture(['gender' => 'A', 'preferred_gender' => 'B', 'approved_fixture' => false]);
        $this->fixture();
        $this->assertCount(0, app(SyntheticEligibility::class)->candidates($viewer));
        $this->app->instance('env', 'production');
        try {
            app(SyntheticEligibility::class)->candidates($viewer);
            $this->fail('Production must be closed.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_each_viewer_safety_gate_and_exact_age_boundaries(): void
    {
        $viewer = $this->fixture(['gender' => 'A', 'preferred_gender' => 'B', 'age_min' => 25, 'age_max' => 30]);
        $low = $this->fixture(['age' => 25]);
        $high = $this->fixture(['age' => 30]);
        $this->assertSame([$low, $high], app(SyntheticEligibility::class)->candidates($viewer)->pluck('id')->all());

        foreach ([['age' => 17], ['active' => false], ['visible' => false], ['approved_fixture' => false], ['gender' => ''], ['preferred_gender' => ''], ['age_min' => 17], ['age_min' => 31, 'age_max' => 30]] as $change) {
            $unsafe = $this->fixture(array_merge(['gender' => 'A', 'preferred_gender' => 'B'], $change));
            $this->assertCount(0, app(SyntheticEligibility::class)->candidates($unsafe));
        }
        $this->assertCount(0, app(SyntheticEligibility::class)->candidates(99999));
    }
}

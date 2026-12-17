<?php

namespace Tests\Feature;

use App\Modules\Discovery\SyntheticScoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SyntheticDiscoveryScoringTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $changes = []): int
    {
        return DB::table('discovery_fixtures')->insertGetId(array_merge([
            'display_name' => 'Fictional member', 'age' => 25, 'gender' => 'B', 'preferred_gender' => 'A',
            'age_min' => 18, 'age_max' => 40, 'visible' => true, 'active' => true, 'approved_fixture' => true,
        ], $changes));
    }

    public function test_scores_are_normalized_explained_ordered_and_exclude_ineligible_people(): void
    {
        $viewer = $this->fixture(['gender' => 'A', 'preferred_gender' => 'B', 'preferred_location' => 'Quetta', 'preferred_education' => 'College', 'preferred_marital_status' => 'Single', 'preferred_language' => 'Urdu']);
        $all = $this->fixture(['location' => 'quetta', 'education' => 'college', 'marital_status' => 'single', 'language' => 'urdu']);
        $partial = $this->fixture(['location' => 'Other', 'education' => 'college', 'marital_status' => 'single', 'language' => 'urdu']);
        $missing = $this->fixture(['location' => null, 'education' => 'college']);
        $tie = $this->fixture(['location' => 'quetta', 'education' => 'college', 'marital_status' => 'single', 'language' => 'urdu']);
        $this->fixture(['visible' => false]);
        $blocked = $this->fixture();
        DB::table('discovery_fixture_blocks')->insert(['blocker_id' => $blocked, 'blocked_id' => $viewer]);

        $ranked = app(SyntheticScoring::class)->ranked($viewer);
        $this->assertSame([$all, $missing, $tie, $partial], $ranked->pluck('id')->all());
        $this->assertSame([100.0, 100.0, 100.0, 70.0], $ranked->pluck('score')->all());
        $this->assertSame(['age', 'education'], array_keys($ranked[1]['factors']));
        $this->assertFalse($ranked[3]['factors']['location']['matched']);
        $this->assertSame(['id', 'display_name', 'age', 'score', 'factors'], array_keys($ranked[0]));
    }

    public function test_weights_are_configurable_but_invalid_values_are_rejected(): void
    {
        $viewer = $this->fixture(['gender' => 'A', 'preferred_gender' => 'B', 'preferred_location' => 'Quetta']);
        $this->fixture(['location' => 'Elsewhere']);
        config(['synthetic_discovery.weights' => ['location' => 75, 'age' => 25, 'education' => 15, 'marital_status' => 15, 'language' => 15]]);
        $this->assertSame(25.0, app(SyntheticScoring::class)->ranked($viewer)[0]['score']);
        config(['synthetic_discovery.weights.age' => 0]);
        $this->expectException(LogicException::class);
        app(SyntheticScoring::class)->ranked($viewer);
    }

    public function test_unqualified_viewer_has_no_results_and_production_is_closed(): void
    {
        $viewer = $this->fixture(['gender' => 'A', 'preferred_gender' => 'B', 'active' => false]);
        $this->fixture();
        $this->assertCount(0, app(SyntheticScoring::class)->ranked($viewer));
        $this->app->instance('env', 'production');
        try {
            app(SyntheticScoring::class)->ranked($viewer);
            $this->fail('Production must be closed.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

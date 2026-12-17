<?php

namespace App\Modules\Discovery;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Ranks fictional eligible fixtures only; not a production compatibility decision. */
final class SyntheticScoring
{
    public function __construct(private readonly SyntheticEligibility $eligibility) {}

    public function ranked(int $viewerId): Collection
    {
        $eligible = $this->eligibility->candidates($viewerId);
        if ($eligible->isEmpty()) {
            return collect();
        }

        $weights = config('synthetic_discovery.weights');
        $factors = ['location', 'age', 'education', 'marital_status', 'language'];
        foreach ($factors as $factor) {
            if (! isset($weights[$factor]) || ! is_numeric($weights[$factor]) || ! is_finite((float) $weights[$factor]) || $weights[$factor] <= 0) {
                throw new LogicException('Synthetic discovery weights must be positive finite numbers.');
            }
        }

        $fixtures = DB::table('discovery_fixtures')->whereIn('id', $eligible->pluck('id')->push($viewerId))->get()->keyBy('id');
        $viewer = $fixtures->get($viewerId);

        return $eligible->map(function ($candidate) use ($fixtures, $viewer, $weights): array {
            $fixture = $fixtures->get($candidate->id);
            $explanation = ['age' => ['matched' => true, 'weight' => (float) $weights['age']]];
            foreach (['location', 'education', 'marital_status', 'language'] as $factor) {
                $preference = trim((string) $viewer->{'preferred_'.$factor});
                $value = trim((string) $fixture->{$factor});
                if ($preference === '' || $value === '') {
                    continue;
                }
                $explanation[$factor] = ['matched' => mb_strtolower($preference) === mb_strtolower($value), 'weight' => (float) $weights[$factor]];
            }
            $total = array_sum(array_column($explanation, 'weight'));
            $matched = array_sum(array_map(fn ($factor) => $factor['matched'] ? $factor['weight'] : 0, $explanation));

            return ['id' => $candidate->id, 'display_name' => $candidate->display_name, 'age' => $candidate->age,
                'score' => round(100 * $matched / $total, 2), 'factors' => $explanation];
        })->sort(fn ($a, $b) => ($b['score'] <=> $a['score']) ?: ($a['id'] <=> $b['id']))->values();
    }
}

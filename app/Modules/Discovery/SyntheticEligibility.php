<?php

namespace App\Modules\Discovery;

use App\Modules\Verification\SyntheticPreview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Fixture simulation only. Never use this as an identity or production eligibility check. */
final class SyntheticEligibility
{
    public function candidates(int $viewerId): Collection
    {
        abort_unless(SyntheticPreview::enabled(), 404);

        $viewer = DB::table('discovery_fixtures')->where('id', $viewerId)
            ->where('active', true)->where('visible', true)->where('approved_fixture', true)
            ->where('age', '>=', 18)->where('age_min', '>=', 18)
            ->whereColumn('age_max', '>=', 'age_min')->first();

        if (! $viewer || trim($viewer->gender) === '' || trim($viewer->preferred_gender) === '') {
            return collect();
        }

        return DB::table('discovery_fixtures as candidate')
            ->where('candidate.id', '!=', $viewer->id)
            ->where('candidate.fixture_group', $viewer->fixture_group)
            ->where('candidate.active', true)->where('candidate.visible', true)->where('candidate.approved_fixture', true)
            ->where('candidate.age', '>=', 18)->where('candidate.age_min', '>=', 18)
            ->whereColumn('candidate.age_max', '>=', 'candidate.age_min')
            ->where('candidate.gender', $viewer->preferred_gender)
            ->where('candidate.preferred_gender', $viewer->gender)
            ->whereBetween('candidate.age', [$viewer->age_min, $viewer->age_max])
            ->where('candidate.age_min', '<=', $viewer->age)->where('candidate.age_max', '>=', $viewer->age)
            ->whereNotExists(function ($query) use ($viewer): void {
                $query->selectRaw('1')->from('discovery_fixture_blocks as blocks')
                    ->where(function ($query) use ($viewer): void {
                        $query->where(function ($query) use ($viewer): void {
                            $query->where('blocks.blocker_id', $viewer->id)->whereColumn('blocks.blocked_id', 'candidate.id');
                        })->orWhere(function ($query) use ($viewer): void {
                            $query->where('blocks.blocked_id', $viewer->id)->whereColumn('blocks.blocker_id', 'candidate.id');
                        });
                    });
            })
            ->orderBy('candidate.id')->get(['candidate.id', 'candidate.display_name', 'candidate.age']);
    }
}

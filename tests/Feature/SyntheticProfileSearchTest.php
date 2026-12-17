<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Preference;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SyntheticProfileSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_age_filter_accepts_80_and_rejects_higher_values(): void
    {
        $search = app(SyntheticProfileSearch::class);
        $this->assertSame(80, $search->validatedFilters(['age_max' => 80])['age_max']);
        $this->expectException(ValidationException::class);
        $search->validatedFilters(['age_max' => 81]);
    }

    public function test_apply_preferences_uses_supported_values_without_modifying_saved_preferences(): void
    {
        $viewer = User::factory()->create(['email' => 'viewer@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        $preference = (new Preference)->forceFill(['user_id' => $viewer->id, 'gender' => 'female', 'age_max' => 35, 'locations' => 'PK', 'education' => "Bachelor's, Master's"]);
        $preference->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $viewer->id, 'data' => ['partner' => ['height_max' => '68']]])->save();
        $response = $this->actingAs($viewer)->get(route('discovery.search', ['apply_preferences' => 1]));
        $response->assertRedirect();
        $response->assertSessionHas('toast', __('search_profiles.preferences_applied'));
        $response->assertSessionMissing('status');
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(['gender' => 'female', 'age_max' => '35', 'height_max' => '68', 'country' => 'PK', 'education_values' => ["Bachelor's", "Master's"]], $query);
        $this->assertSame("Bachelor's, Master's", $preference->fresh()->education);
    }

    public function test_preference_success_uses_the_shared_toast_instead_of_an_inline_status_banner(): void
    {
        $viewer = User::factory()->create(['email' => 'viewer@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);

        $this->actingAs($viewer)->followingRedirects()
            ->get(route('discovery.search', ['apply_preferences' => 1]))
            ->assertOk()
            ->assertSee('data-toast-region', false)
            ->assertSee(__('search_profiles.preferences_applied'))
            ->assertDontSee('Your profile is discoverable.')
            ->assertSessionMissing('status');
    }

    public function test_preferences_use_viewers_country_and_distinguish_unknown_children(): void
    {
        $viewer = User::factory()->create(['email' => 'viewer@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        (new Profile)->forceFill(['user_id' => $viewer->id, 'country' => 'US'])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $viewer->id, 'data' => ['partner' => ['accept_children' => 'no', 'overseas' => 'no']]])->save();
        $response = $this->actingAs($viewer)->get(route('discovery.search', ['apply_preferences' => 1]));
        $response->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('exclude_yes', $query['children_status']);
        $this->assertSame('US', $query['residence_country']);
    }

    public function test_applying_legacy_age_preference_explains_it_was_not_applied(): void
    {
        $viewer = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        (new Preference)->forceFill(['user_id' => $viewer->id, 'age_max' => 90])->save();
        $response = $this->actingAs($viewer)->get(route('discovery.search', ['apply_preferences' => 1]));
        $response->assertRedirect()->assertSessionHas('toast', fn ($message) => str_contains($message, __('search_profiles.age_preference_not_applied')));
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertArrayNotHasKey('age_max', $query);
        $this->assertDatabaseHas('preferences', ['user_id' => $viewer->id, 'age_max' => 90]);
    }

    public function test_search_database_failure_has_a_safe_retry_link_with_filters(): void
    {
        $viewer = User::factory()->create(['email' => 'viewer@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        Log::shouldReceive('warning')->once()->with('Synthetic profile search is temporarily unavailable.', ['exception' => QueryException::class]);
        DB::listen(function ($query): void {
            if (str_contains($query->sql, 'profile_search_index')) {
                throw new QueryException('sqlite', 'synthetic sensitive value', [], new \RuntimeException('database unavailable'));
            }
        });
        $this->actingAs($viewer)->get(route('discovery.search', ['city' => 'Quetta', 'gender' => 'female']))->assertStatus(503)->assertSee('Search is temporarily unavailable')->assertSee('city=Quetta')->assertDontSee('synthetic sensitive value')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_combined_filters_pagination_and_sort_use_only_current_synthetic_accounts(): void
    {
        $viewer = User::factory()->create(['email' => 'viewer@example.test', 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
        for ($i = 0; $i < 101; $i++) {
            $member = User::factory()->create(['email' => "candidate{$i}@example.test", 'birth_date' => (1950 + $i % 50).'-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
            (new Profile)->forceFill(['user_id' => $member->id, 'display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => $i === 0 ? 'Lahore' : 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
            (new MemberProfileDetails)->forceFill(['user_id' => $member->id, 'data' => ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student']]])->save();
            (new MemberProfilePhoto)->forceFill(['id' => (string) Str::uuid(), 'user_id' => $member->id, 'storage_key' => 'synthetic.enc', 'is_primary' => true, 'status' => 'approved'])->save();
            DB::table('profile_publication_consents')->insert(['user_id' => $member->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);
            app(ProfileSearchIndex::class)->refresh($member);
        }
        $search = app(SyntheticProfileSearch::class);
        DB::enableQueryLog();
        $search->search($viewer, ['country' => 'PK', 'city' => 'Lahore']);
        $oneResultQueries = count(DB::getQueryLog());
        DB::flushQueryLog();
        $first = $search->search($viewer, ['country' => 'PK', 'gender' => 'female', 'sort' => 'age_asc']);
        $manyResultQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $second = $search->search($viewer, ['country' => 'PK', 'gender' => 'female', 'sort' => 'age_asc', 'page' => 2]);
        $this->assertLessThanOrEqual($oneResultQueries + 110, $manyResultQueries, 'Candidate checks should be batched, with only the returned page rechecked individually.');
        $this->assertSame(101, $first->total());
        $this->assertCount(20, $first->items());
        $this->assertCount(20, $second->items());
        $this->assertLessThan($second->items()[0]['age'], $first->items()[0]['age']);
        $this->assertSame(100, $search->search($viewer, ['country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's"])->total());
        $this->assertSame(100, $search->search($viewer, ['country_values' => ['PK', 'US'], 'education_values' => ["Bachelor's", "Master's"], 'city' => 'Quetta'])->total());
        $this->assertSame(0, $search->search($viewer, ['country_values' => ['US'], 'education_values' => ["Bachelor's", "Master's"]])->total());
        $this->assertSame(0, $search->search($viewer, ['country' => 'PK', 'gender' => 'male'])->total());
        $firstCandidate = User::query()->where('email', 'candidate0@example.test')->firstOrFail();
        $firstDetails = MemberProfileDetails::query()->where('user_id', $firstCandidate->id)->firstOrFail();
        $candidateData = $firstDetails->data;
        $candidateData['basic']['have_children'] = 'yes';
        $candidateData['basic']['children_count'] = 1;
        $candidateData['partner'] = ['accept_children' => 'no', 'overseas' => 'yes'];
        $candidateData['privacy'] = ['disclose_family' => true, 'disclose_partner' => true];
        $firstDetails->data = $candidateData;
        $firstDetails->save();
        $this->assertSame(1, $search->search($viewer, ['children_status' => 'yes', 'accept_overseas' => 'yes'])->total());
        $this->assertSame(0, $search->search($viewer, ['children_status' => 'no'])->total());
        $this->assertSame(100, $search->search($viewer, ['children_status' => 'exclude_yes'])->total());
        $this->assertSame(1, $search->search($viewer, ['accept_children' => 'no'])->total());
        $this->assertSame(0, $search->search($viewer, ['country' => 'PK', 'residence_country' => 'US'])->total());
        $candidateData['privacy']['disclose_family'] = false;
        $candidateData['privacy']['disclose_partner'] = false;
        $firstDetails->data = $candidateData;
        $firstDetails->save();
        $this->assertSame(0, $search->search($viewer, ['children_status' => 'yes'])->total());
        $this->assertSame(101, $search->search($viewer, ['children_status' => 'exclude_yes'])->total());
        $this->assertSame(0, $search->search($viewer, ['accept_overseas' => 'yes'])->total());
        $candidateData['culture'] = ['consented_at' => now()->toIso8601String(), 'ethnicity' => ['Hazara', 'Baloch']];
        $firstDetails->data = $candidateData;
        $firstDetails->save();
        app(ProfileSearchIndex::class)->refresh($firstCandidate);
        $this->assertNull(DB::table('profile_search_index')->where('user_id', $firstCandidate->id)->value('ethnicity'));
        $this->assertSame(0, $search->search($viewer, ['ethnicity_values' => ['Hazara']])->total());
        $candidateData['culture']['ethnicity_search_consented_at'] = now()->toIso8601String();
        $firstDetails->data = $candidateData;
        $firstDetails->save();
        app(ProfileSearchIndex::class)->refresh($firstCandidate);
        $this->assertSame(1, $search->search($viewer, ['ethnicity_values' => ['Hazara', 'Punjabi']])->total());
        unset($candidateData['culture']['ethnicity_search_consented_at']);
        $firstDetails->data = $candidateData;
        $firstDetails->save();
        $this->assertSame(0, $search->search($viewer, ['ethnicity_values' => ['Hazara']])->total(), 'A stale index must not override withdrawn consent.');
        app(ProfileSearchIndex::class)->refresh($firstCandidate);
        $this->assertNull(DB::table('profile_search_index')->where('user_id', $firstCandidate->id)->value('ethnicity'));
        $reviewed = User::query()->where('email', 'candidate0@example.test')->firstOrFail();
        $reviewed->forceFill(['identity_verified_at' => now()])->save();
        DB::table('identity_verifications')->insert(['user_id' => $reviewed->id, 'method' => 'cnic', 'status' => 'approved', 'consented_at' => now(), 'consent_version' => 'test', 'submitted_at' => now(), 'reviewed_at' => now()]);
        $this->assertSame(1, $search->search($viewer, ['review_status' => 'reviewed', 'city' => 'Lahore'])->total());
        $this->assertSame(1, $search->search($viewer, ['review_status' => 'id'])->total());
        $this->assertSame(0, $search->search($viewer, ['review_status' => 'photo'])->total());
        DB::table('member_blocks')->insert(['blocker_id' => $reviewed->id, 'blocked_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, $search->search($viewer, ['review_status' => 'reviewed'])->total());
        $this->assertSame(100, $search->search($viewer, ['country_values' => ['PK', 'US']])->total());
    }
}

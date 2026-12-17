<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticProfileSearch;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchProfileGridCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    private function eligibleMember(string $name, string $photoVisibility = 'hidden', ?string $displayName = null): array
    {
        $member = User::factory()->create([
            'name' => $name,
            'birth_date' => '1990-01-01',
            'adult_declared_at' => now(),
            'profile_created_for' => 'myself',
            'candidate_role' => 'bride',
        ]);
        (new Profile)->forceFill([
            'user_id' => $member->id,
            'display_name' => $displayName ?? $name,
            'gender' => 'female',
            'marital_status' => 'Never married',
            'country' => 'PK',
            'city' => 'Quetta',
            'education' => "Bachelor's",
            'occupation' => 'Teacher',
            'visible' => true,
        ])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $member->id, 'data' => [
            'location' => ['nationality' => 'PK', 'state' => 'Balochistan'],
            'career' => ['employment_status' => 'Employed'],
            'privacy' => ['display_name_visibility' => 'Display name', 'photo_visibility' => $photoVisibility, 'interests_from' => 'eligible'],
        ]])->save();
        $photo = new MemberProfilePhoto;
        $photo->forceFill([
            'id' => (string) Str::uuid(),
            'user_id' => $member->id,
            'storage_key' => 'fixture/'.Str::uuid().'.enc',
            'is_primary' => true,
            'status' => 'approved',
        ])->save();
        DB::table('profile_publication_consents')->insert([
            'user_id' => $member->id,
            'consented_at' => now(),
            'version' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(ProfileSearchIndex::class)->refresh($member);

        return [$member, $photo];
    }

    public function test_grid_card_hides_profile_code_and_uses_a_neutral_locked_avatar_without_photo_grant(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        [$candidate] = $this->eligibleMember('Candidate Legal Name', 'approved', 'Ayesha Noor');
        $code = app(SyntheticProfileSearch::class)->publicId($candidate);

        $response = $this->actingAs($viewer)->get(route('discovery.search', ['gender' => 'female']))
            ->assertOk()
            ->assertSee('profile-search-results', false)
            ->assertSee('Ayesha Noor')
            ->assertSee('profile-search-placeholder-lock', false)
            ->assertSee('profile-search-card-actions', false)
            ->assertSee(__('search_profiles.view_profile'))
            ->assertDontSee($code.' ·', false)
            ->assertDontSee(route('discovery.photos.image', ['profileId' => $code, 'photo' => MemberProfilePhoto::where('user_id', $candidate->id)->value('id')]), false);

        $this->assertSame(1, substr_count($response->getContent(), 'profile-search-card"'));
    }

    public function test_search_filters_keep_the_existing_query_parameters_in_the_compact_layout(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');

        $this->actingAs($viewer)->get(route('discovery.search', [
            'age_min' => 20,
            'age_max' => 30,
            'country' => 'PK',
            'city' => 'Quetta',
            'sect' => 'Sunni',
            'religion' => 'Islam',
            'education' => "Bachelor's",
            'profession' => 'Teacher',
            'profile_id' => 'BHM-123456789012345678901234',
            'sort' => 'age_asc',
            'view' => 'list',
        ]))->assertOk()
            ->assertSee('profile-search-primary-fields', false)
            ->assertSee('profile-search-results-toolbar', false)
            ->assertSee('profile-search-advanced', false)
            ->assertSee('profile-search-advanced-group', false)
            ->assertSee('profile-search-advanced-footer', false)
            ->assertSee('data-dual-range', false)
            ->assertSee('data-profile-choice', false)
            ->assertSee('profile-search-utility-actions', false)
            ->assertSeeInOrder(['class="profile-search-primary-fields"', 'profile-search-submit', 'id="profile-search-advanced"', 'profile-search-advanced-group', 'name="city"'])
            ->assertSee('name="age_min"', false)
            ->assertSee('name="age_max"', false)
            ->assertSee('name="country"', false)
            ->assertSee('name="city"', false)
            ->assertSee('name="sect"', false)
            ->assertSee('name="education"', false)
            ->assertSee('name="profession"', false)
            ->assertSee('type="hidden" name="profile_id"', false)
            ->assertSee('form="profile-search-filter-form" name="sort"', false)
            ->assertSee('form="profile-search-filter-form" type="radio" name="view"', false)
            ->assertSee('value="age_asc" selected', false)
            ->assertSee('value="list" checked', false)
            ->assertSee('name="filters[sort]" value="age_asc"', false)
            ->assertSee('name="filters[view]" value="list"', false)
            ->assertSee(route('discovery.saved-searches'), false)
            ->assertDontSee(route('discovery.photo-requests'), false)
            ->assertSee(route('discovery.interaction-notifications'), false)
            ->assertSee('aria-label="'.__('search_profiles.applied').'"', false);

        $this->withSession(['locale' => 'ur'])->actingAs($viewer)->get(route('discovery.search'))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('search_profiles.age_range', [], 'ur'));

        $this->actingAs($viewer)->get(route('discovery.search'))->assertOk()
            ->assertDontSee('name="profile_id"', false)
            ->assertDontSee('name="children_status"', false)
            ->assertDontSee('name="accept_children"', false)
            ->assertDontSee('name="accept_overseas"', false)
            ->assertDontSee('name="review_status"', false);
    }

    public function test_advanced_filter_count_preview_uses_the_same_authorized_search_results(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        $this->eligibleMember('Candidate Member');

        $this->actingAs($viewer)->get(route('discovery.search', ['preview_count' => 1, 'gender' => 'female']))
            ->assertOk()
            ->assertJson(['count' => 1])
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($viewer)->get(route('discovery.search', ['preview_count' => 1, 'country_values' => ['GB']]))
            ->assertOk()
            ->assertJson(['count' => 0]);
    }

    public function test_preview_rate_limit_does_not_block_search_page_navigation(): void
    {
        $viewer = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'candidate_role' => null]);
        $this->actingAs($viewer);
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson(route('discovery.search', ['preview_count' => 1]))->assertOk();
        }
        $this->getJson(route('discovery.search', ['preview_count' => 1]))->assertTooManyRequests();
        $this->get(route('discovery.search'))->assertOk();
    }

    public function test_search_card_only_renders_the_photo_after_explicit_access_is_approved(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        [$candidate, $photo] = $this->eligibleMember('Ayesha Noor', 'approved');
        $code = app(SyntheticProfileSearch::class)->publicId($candidate);
        DB::table('member_photo_access_requests')->insert([
            'requester_id' => $viewer->id,
            'owner_id' => $candidate->id,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($viewer)->get(route('discovery.search', ['gender' => 'female']))
            ->assertOk()
            ->assertSee(route('discovery.photos.image', ['profileId' => $code, 'photo' => $photo->id]), false)
            ->assertDontSee('profile-search-placeholder-lock', false);
    }

    public function test_explicitly_public_alias_is_shown_without_exposing_account_name(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        [$candidate] = $this->eligibleMember('Candidate Legal Name', 'hidden', 'Candidate Public Alias');

        $this->actingAs($viewer)->get(route('discovery.search', ['gender' => 'female']))
            ->assertOk()
            ->assertSee('Candidate Public Alias')
            ->assertDontSee('Candidate Legal Name')
            ->assertDontSee(__('search_profiles.private_member_label'));
    }

    public function test_card_uses_only_actual_review_badges_and_exposes_save_state(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        [$reviewed] = $this->eligibleMember('Reviewed Member');
        $this->eligibleMember('Unreviewed Member');
        $reviewed->forceFill(['identity_verified_at' => now()])->save();
        DB::table('identity_verifications')->insert(['user_id' => $reviewed->id, 'method' => 'cnic', 'status' => 'approved', 'consented_at' => now(), 'consent_version' => 'test', 'submitted_at' => now(), 'reviewed_at' => now()]);

        $response = $this->actingAs($viewer)->get(route('discovery.search', ['gender' => 'female']))
            ->assertOk()->assertSee(__('review_badge.id'))->assertSee('aria-pressed="false"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'class="profile-search-review-badge"'));
    }

    public function test_profile_details_render_a_photo_only_after_current_viewer_grant(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        [$candidate, $photo] = $this->eligibleMember('Candidate', 'approved');
        $code = app(SyntheticProfileSearch::class)->publicId($candidate);
        $url = route('discovery.photos.image', ['profileId' => $code, 'photo' => $photo->id]);

        $this->actingAs($viewer)->get(route('discovery.search.profile', $code))
            ->assertOk()
            ->assertSee('profile-search-detail-overview', false)
            ->assertSee('profile-search-detail-grid', false)
            ->assertSee(__('search_profiles.personal_details'))
            ->assertSee(__('search_profiles.education_profession'))
            ->assertSee('baham-button--outline-burgundy', false)
            ->assertSee('<h1>'.__('search_profiles.private_member_label').'</h1>', false)
            ->assertDontSee(__('search_profiles.unavailable'))
            ->assertSee('profile-search-placeholder-lock', false)
            ->assertDontSee($url, false);

        DB::table('member_photo_access_requests')->insert([
            'requester_id' => $viewer->id,
            'owner_id' => $candidate->id,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($viewer)->get(route('discovery.search.profile', $code))
            ->assertOk()
            ->assertSee($url, false)
            ->assertDontSee('profile-search-placeholder-lock', false);
    }

    public function test_page_size_is_validated_applied_and_preserved_with_numbered_pagination(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        for ($index = 1; $index <= 11; $index++) {
            $this->eligibleMember('Candidate '.$index);
        }

        $this->actingAs($viewer)->get(route('discovery.search', ['per_page' => 10, 'gender' => 'female']))
            ->assertOk()
            ->assertSee('Showing 1–10 of 11 profiles')
            ->assertSee('value="10" selected', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('page=2', false);

        $this->actingAs($viewer)->get(route('discovery.search', ['per_page' => 10, 'page' => 2, 'gender' => 'female']))
            ->assertOk()
            ->assertSee('Showing 11–11 of 11 profiles')
            ->assertSee('value="10" selected', false)
            ->assertSee('aria-current="page"', false);

        $this->actingAs($viewer)->get(route('discovery.search', ['per_page' => 15]))
            ->assertSessionHasErrors('per_page');
    }

    public function test_search_defaults_to_the_other_gender_and_allows_an_explicit_choice(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        [$bride] = $this->eligibleMember('Bride Legal', 'hidden', 'Bride Alias');
        [$groom] = $this->eligibleMember('Groom Legal', 'hidden', 'Groom Alias');
        Profile::where('user_id', $groom->id)->update(['gender' => 'male']);
        app(ProfileSearchIndex::class)->refresh($groom);

        $this->actingAs($viewer)->get(route('discovery.search'))->assertOk()
            ->assertSee('value="male" selected', false)->assertSee('Groom Alias')->assertDontSee('Bride Alias');
        $this->get(route('discovery.search', ['gender' => 'female']))->assertOk()
            ->assertSee('Bride Alias')->assertDontSee('Groom Alias');

        Profile::where('user_id', $viewer->id)->update(['gender' => 'male']);
        $this->get(route('discovery.search'))->assertOk()
            ->assertSee('value="female" selected', false)->assertSee('Bride Alias')->assertDontSee('Groom Alias');
    }

    public function test_search_requests_a_choice_when_the_member_has_no_gender(): void
    {
        $viewer = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'candidate_role' => null]);
        $this->actingAs($viewer)->get(route('discovery.search'))->assertOk()
            ->assertSee(__('search_profiles.choose_gender'))->assertSee('value="" selected disabled', false)
            ->assertDontSee(__('search_profiles.any_gender'));
    }

    public function test_empty_search_shows_contextual_guidance_and_clear_filters_preserves_gender(): void
    {
        [$viewer] = $this->eligibleMember('Viewer Member');
        $this->actingAs($viewer)->get(route('discovery.search', ['gender' => 'female', 'age_min' => 35]))
            ->assertOk()->assertSee(__('search_profiles.empty_refined_help'))
            ->assertSee(route('discovery.search', ['gender' => 'female']))
            ->assertSee(__('search_profiles.clear_search_filters'));
        $this->get(route('discovery.search', ['gender' => 'male']))
            ->assertOk()->assertSee(__('search_profiles.empty_unfiltered_help'))
            ->assertDontSee(__('search_profiles.clear_search_filters'));
    }
}

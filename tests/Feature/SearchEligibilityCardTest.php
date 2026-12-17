<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchEligibilityCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
    }

    private function searchMember(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'birth_date' => '1990-01-01',
            'adult_declared_at' => now(),
        ], $attributes));
    }

    public function test_search_shows_only_current_requirements_with_direct_resolution_links(): void
    {
        $member = $this->searchMember();

        $response = $this->actingAs($member)->get(route('discovery.search'))->assertOk();

        $response->assertSee('Your profile is not yet discoverable')
            ->assertSee('Complete your profile')
            ->assertSee('Get a profile photo approved')
            ->assertSee('Give publication consent')
            ->assertSee('Enable profile visibility')
            ->assertDontSee('Only eligible members who have chosen to be discoverable appear in search.')
            ->assertDontSee('Confirm your age')
            ->assertDontSee('Verify your email')
            ->assertSee(route('profile.edit').'#profile-section-basic', false)
            ->assertSee(route('profile.edit').'#profile-section-photos', false)
            ->assertSee(route('member.home').'#profile-visibility', false)
            ->assertSee(route('settings.edit', ['section' => 'privacy']), false);
    }

    public function test_pending_photo_is_shown_as_under_review_without_an_upload_again_prompt(): void
    {
        $member = $this->searchMember();
        (new MemberProfilePhoto)->forceFill([
            'id' => (string) Str::uuid(),
            'user_id' => $member->id,
            'storage_key' => 'private/pending-photo.enc',
            'status' => 'pending',
        ])->save();

        $this->actingAs($member)->get(route('discovery.search'))
            ->assertOk()
            ->assertSee('Photo pending review')
            ->assertSee('You do not need to upload it again.')
            ->assertDontSee('Add a profile photo and wait for approval.');
    }

    public function test_fully_eligible_member_sees_one_compact_discoverability_status(): void
    {
        $member = $this->searchMember(['profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        (new Profile)->forceFill([
            'user_id' => $member->id,
            'display_name' => 'Eligible member',
            'gender' => 'female',
            'marital_status' => 'Never married',
            'country' => 'PK',
            'city' => 'Quetta',
            'education' => "Bachelor's",
            'visible' => true,
        ])->save();
        (new MemberProfileDetails)->forceFill(['user_id' => $member->id, 'data' => [
            'location' => ['nationality' => 'PK', 'state' => 'Balochistan'],
            'career' => ['employment_status' => 'Student'],
        ]])->save();
        (new MemberProfilePhoto)->forceFill([
            'id' => (string) Str::uuid(),
            'user_id' => $member->id,
            'storage_key' => 'private/approved-photo.enc',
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

        $this->actingAs($member)->get(route('discovery.search'))
            ->assertOk()
            ->assertSee('Your profile is discoverable.')
            ->assertDontSee('Your profile is not yet discoverable')
            ->assertDontSee('Only eligible members who have chosen to be discoverable appear in search.');
    }
}

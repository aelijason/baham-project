<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\ProfileDiscoveryEligibility;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\MemberProfilePhoto;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileCompletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileDiscoveryRulesTest extends TestCase
{
    use RefreshDatabase;

    private function readyMember(): User
    {
        $user = User::factory()->create(['birth_date' => '1990-01-01', 'adult_declared_at' => now(), 'profile_created_for' => 'myself', 'candidate_role' => 'bride']);
        $profile = new Profile;
        $profile->forceFill(['user_id' => $user->id, 'display_name' => 'Synthetic', 'gender' => 'female', 'marital_status' => 'Never married', 'country' => 'PK', 'city' => 'Quetta', 'education' => "Bachelor's", 'visible' => true])->save();
        $details = new MemberProfileDetails;
        $details->user_id = $user->id;
        $details->data = ['location' => ['nationality' => 'PK', 'state' => 'Balochistan'], 'career' => ['employment_status' => 'Student']];
        $details->save();
        $photo = new MemberProfilePhoto;
        $photo->forceFill(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'storage_key' => 'synthetic.enc', 'is_primary' => true, 'status' => 'approved'])->save();
        DB::table('profile_publication_consents')->insert(['user_id' => $user->id, 'consented_at' => now(), 'version' => 'test', 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    public function test_completion_is_dynamic_and_optional_fields_do_not_count(): void
    {
        $user = $this->readyMember();
        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $details = MemberProfileDetails::where('user_id', $user->id)->firstOrFail();
        $before = ProfileCompletion::progress($user, $profile, $details);
        $this->assertSame(100, $before['percent']);
        $data = $details->data;
        $data['basic']['have_children'] = 'yes';
        $details->data = $data;
        $details->save();
        $after = ProfileCompletion::progress($user, $profile, $details);
        $this->assertSame($before['total'] + 1, $after['total']);
        $this->assertFalse($after['complete']);
        $data['basic']['children_count'] = 1;
        $details->data = $data;
        $this->assertTrue(ProfileCompletion::progress($user, $profile, $details)['complete']);
    }

    public function test_invalid_required_values_do_not_count_toward_completion(): void
    {
        $user = $this->readyMember();
        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $details = MemberProfileDetails::where('user_id', $user->id)->firstOrFail();
        $profile->city = '';
        $this->assertFalse(ProfileCompletion::requiredFields($user, $profile, $details)['location']['city']);
        $profile->city = 'Quetta';
        $user->birth_date = now()->subYears(17)->format('Y-m-d');
        $this->assertFalse(ProfileCompletion::requiredFields($user, $profile, $details)['basic']['birth_date']);
        $this->assertFalse(ProfileCompletion::progress($user, $profile, $details)['complete']);
    }

    public function test_eligibility_is_recomputed_and_does_not_require_identity(): void
    {
        $member = $this->readyMember();
        $service = app(ProfileDiscoveryEligibility::class);
        $this->assertTrue($service->eligible($member));
        $this->assertFalse($service->canViewerAccess(User::factory()->create(), $member));
        $this->assertFalse($service->eligibleForContactExchange($member));
        MemberProfilePhoto::where('user_id', $member->id)->update(['status' => 'revoked']);
        $this->assertContains('photo', $service->reasons($member));
        MemberProfilePhoto::where('user_id', $member->id)->update(['status' => 'approved']);
        MemberProfilePhoto::where('user_id', $member->id)->delete();
        $this->assertContains('photo', $service->reasons($member));
        DB::table('profile_publication_consents')->where('user_id', $member->id)->update(['withdrawn_at' => now()]);
        $this->assertContains('consent', $service->reasons($member));
        $member->forceFill(['birth_date' => '2015-01-01', 'suspended_at' => now()])->save();
        $this->assertContains('adult', $service->reasons($member->fresh()));
        $this->assertContains('inactive', $service->reasons($member->fresh()));
    }

    public function test_consent_is_owner_scoped_and_can_be_withdrawn(): void
    {
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp']);
        $member = $this->readyMember();
        $this->actingAs($member)->post(route('profile.publication-consent'), ['action' => 'grant'])->assertSessionHasErrors('candidate_declaration');
        $this->post(route('profile.publication-consent'), ['action' => 'withdraw'])->assertRedirect();
        $this->assertContains('consent', app(ProfileDiscoveryEligibility::class)->reasons($member));
        $this->post(route('profile.publication-consent'), ['action' => 'grant', 'candidate_declaration' => 1])->assertRedirect();
        $this->assertTrue(app(ProfileDiscoveryEligibility::class)->eligible($member));
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('profile.publication-consent'), ['action' => 'withdraw', 'user_id' => $member->id])->assertRedirect();
        $this->assertTrue(app(ProfileDiscoveryEligibility::class)->eligible($member));
    }
}

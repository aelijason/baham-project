<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\SyntheticDisclosurePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticDisclosurePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_test_payments_and_separate_owner_consent_are_required_and_revocable(): void
    {
        $member = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $fixture = DB::table('discovery_fixtures')->where('fixture_key', 'demo-v1-1')->value('id');
        $this->actingAs($member)->post('/member/discovery-preview/'.$fixture.'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$fixture.'/decision', ['decision' => 'accepted'])->assertRedirect();
        $match = DB::table('synthetic_matches')->where('user_id', $member->id)->value('id');
        $policy = app(SyntheticDisclosurePolicy::class);
        $allows = fn ($owner, $kind) => $policy->allows($member, $match, $owner, $kind);
        $this->assertFalse($allows('example', 'contact'));
        DB::table('synthetic_chat_payment_fixtures')->insert(['match_id' => $match, 'test_viewer_confirmed' => true, 'test_example_confirmed' => false]);
        DB::table('synthetic_disclosure_consents')->insert(['match_id' => $match, 'viewer_contact' => true, 'example_contact' => true, 'viewer_photo' => false, 'example_photo' => false]);
        $this->assertFalse($allows('example', 'contact'));
        DB::table('synthetic_chat_payment_fixtures')->where('match_id', $match)->update(['test_example_confirmed' => true]);
        $this->assertTrue($allows('example', 'contact'));
        $this->assertTrue($allows('viewer', 'contact'));
        $this->assertFalse($allows('example', 'photo'));
        DB::table('synthetic_disclosure_consents')->where('match_id', $match)->update(['example_contact' => false, 'example_photo' => true]);
        $this->assertFalse($allows('example', 'contact'));
        $this->assertTrue($allows('example', 'photo'));
        $this->assertTrue($allows('viewer', 'contact'));
        $this->assertFalse($policy->allows($member, $match, 'example_contact', 'photo'));
        $other = User::factory()->create(['email' => Str::uuid().'@example.test']);
        $this->assertFalse($policy->allows($other, $match, 'example', 'photo'));
        $this->post('/member/discovery-preview/'.$fixture.'/block')->assertRedirect();
        $this->assertFalse($allows('example', 'photo'));
        $this->assertDatabaseCount('synthetic_payment_records', 0);
    }
}

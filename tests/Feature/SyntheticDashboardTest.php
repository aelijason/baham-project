<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\SyntheticDashboard;
use App\Modules\Identity\Enums\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $changes = []): User
    {
        return User::factory()->create(array_merge(['email' => Str::uuid().'@example.test'], $changes));
    }

    public function test_counts_belong_only_to_member_and_exclude_expired_pending_requests(): void
    {
        $user = $this->member();
        $other = $this->member();
        $ids = DB::table('discovery_fixtures')->whereIn('fixture_key', ['demo-v1-1', 'demo-v1-2', 'demo-v1-3'])->orderBy('id')->pluck('id');
        $this->actingAs($user)->post('/member/discovery-preview/'.$ids[0].'/like')->assertRedirect();
        $this->post('/member/discovery-preview/'.$ids[0].'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$ids[0].'/decision', ['decision' => 'accepted'])->assertRedirect();
        $this->post('/member/discovery-preview/'.$ids[1].'/request')->assertRedirect();
        $this->post('/member/discovery-preview/'.$ids[2].'/request')->assertRedirect();
        DB::table('synthetic_match_requests')->where('user_id', $user->id)->where('fixture_id', $ids[2])->update(['expires_at' => now()->subSecond()]);
        $this->actingAs($other)->post('/member/discovery-preview/'.$ids[0].'/like')->assertRedirect();
        $this->post('/member/discovery-preview/'.$ids[0].'/request')->assertRedirect();
        DB::table('profiles')->insert(['user_id' => $user->id, 'completed_at' => now()]);
        DB::table('synthetic_verifications')->insert(['user_id' => $user->id, 'status' => 'approved']);

        $stats = app(SyntheticDashboard::class)->forUser($user);
        $this->assertSame(['likes' => 1, 'pending' => 1, 'matches' => 1, 'updates' => 4, 'unread' => 4, 'profile_complete' => true, 'verification' => 'approved'], $stats);
        $response = $this->actingAs($user)->get('/member')->assertOk()->assertSee('Your test activity')->assertSee('Simulated matches created')->assertSee('Test approved');
        $response->assertDontSee($other->email)->assertDontSee('real member matches');
        $this->assertSame(0, app(SyntheticDashboard::class)->forUser($this->member())['updates']);
    }

    public function test_dashboard_is_hidden_for_non_synthetic_or_non_member_accounts_and_disabled_preview(): void
    {
        $agent = $this->member(['role' => Role::Agent]);
        $this->actingAs($agent)->get('/agent')->assertOk()->assertDontSee('Your test activity');
        $real = $this->member(['email' => 'real@gmail.com']);
        $this->actingAs($real)->get('/member')->assertOk()->assertDontSee('Your test activity');
        try {
            app(SyntheticDashboard::class)->forUser($real);
            $this->fail('Non-synthetic account must be denied.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
        $member = $this->member();
        config(['synthetic_verification.enabled' => false]);
        $this->actingAs($member)->get('/member')->assertOk()->assertDontSee('Your test activity');
    }

    public function test_empty_dashboard_and_urdu_labels(): void
    {
        $member = $this->member(['locale' => 'ur']);
        $response = $this->actingAs($member)->get('/member')->assertOk()->assertSee('آپ کی آزمائشی سرگرمی')->assertSee('dir="rtl"', false);
        $response->assertSee('درج شدہ آزمائشی پسند')->assertSee('جمع نہیں ہوئی');
        $this->assertSame(['likes' => 0, 'pending' => 0, 'matches' => 0, 'updates' => 0, 'unread' => 0, 'profile_complete' => false, 'verification' => 'none'], app(SyntheticDashboard::class)->forUser($member));
    }
}

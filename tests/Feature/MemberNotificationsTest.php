<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\MemberNotifier;
use App\Modules\Notifications\NotificationCatalog;
use App\Modules\Profiles\Models\MemberProfileDetails;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_normal_member_inbox_is_private_and_uses_real_persisted_events(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        app(MemberNotifier::class)->record($owner, 'password_changed', 'security:event:1');
        app(MemberNotifier::class)->record($owner, 'password_changed', 'security:event:1');
        app(MemberNotifier::class)->record($other, 'password_changed', 'security:event:2');
        $id = DB::table('member_notifications')->where('recipient_id', $owner->id)->value('id');
        $this->assertDatabaseCount('member_notifications', 2);

        $this->get(route('member.notifications'))->assertForbidden();
        $this->actingAs($owner)->get(route('member.notifications'))->assertOk()->assertSee('Password changed')->assertSee('1 results')->assertDontSee('security:event:2')
            ->assertViewHas('stats', fn ($stats) => $stats['account'] === 1 && $stats['interactions'] === 0 && $stats['membership'] === 0);
        $this->get(route('member.notifications.feed'))->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('counts.total', 1)->assertJsonPath('counts.account', 1);
        $this->get(route('member.notifications', ['q' => 'پاس ورڈ']))->assertOk()->assertSee('1 results');
        $this->get(route('member.notifications', ['tab' => 'archived']))->assertOk()->assertSee('0 results');
        $this->get(route('member.notifications.show', $id))->assertOk()->assertSee('Password changed');
        $this->get(route('member.notifications.feed'))->assertJsonPath('unread', 0);
        $this->actingAs($other)->get(route('member.notifications.show', $id))->assertNotFound();
        $this->patch(route('member.notifications.update', $id), ['action' => 'archive'])->assertNotFound();
        $this->post(route('member.notifications.bulk'), ['action' => 'read', 'ids' => [$id]])->assertNotFound();
        $this->post(route('member.notifications.bulk'), ['action' => 'archive', 'ids' => [$id]])->assertNotFound();
        $this->post(route('member.notifications.bulk'), ['action' => 'restore', 'ids' => [$id]])->assertNotFound();
        $this->assertDatabaseHas('member_notifications', ['id' => $id, 'recipient_id' => $owner->id, 'archived_at' => null]);
    }

    public function test_bulk_actions_validate_ownership_archive_and_restore_without_deleting_history(): void
    {
        $owner = User::factory()->create();
        app(MemberNotifier::class)->record($owner, 'password_changed', 'security:one');
        app(MemberNotifier::class)->record($owner, 'password_changed', 'security:two');
        $ids = DB::table('member_notifications')->where('recipient_id', $owner->id)->pluck('id')->all();
        $this->actingAs($owner)->post(route('member.notifications.bulk'), ['action' => 'read', 'ids' => $ids])->assertRedirect();
        $this->assertSame(0, DB::table('member_notifications')->where('recipient_id', $owner->id)->whereNull('read_at')->count());
        $this->post(route('member.notifications.bulk'), ['action' => 'archive', 'ids' => $ids])->assertRedirect();
        $this->get(route('member.notifications.feed'))->assertJsonPath('unread', 0);
        $this->get(route('member.notifications', ['tab' => 'archived']))->assertOk()->assertSee('2 results');
        $this->post(route('member.notifications.bulk'), ['action' => 'restore', 'ids' => $ids])->assertRedirect();
        $this->assertSame(2, DB::table('member_notifications')->where('recipient_id', $owner->id)->whereNull('archived_at')->count());
        $this->post(route('member.notifications.bulk'), ['action' => 'unread', 'ids' => $ids])->assertRedirect();
        $this->post(route('member.notifications.bulk'), ['action' => 'read_all'])->assertRedirect();
        $this->assertSame(0, DB::table('member_notifications')->where('recipient_id', $owner->id)->whereNull('read_at')->count());
        $this->post(route('member.notifications.bulk'), ['action' => 'archive', 'ids' => ['not-a-uuid']])->assertSessionHasErrors('ids.0');
    }

    public function test_filters_pagination_and_preferences_use_only_authorized_records(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        for ($i = 1; $i <= 11; $i++) {
            app(MemberNotifier::class)->record($owner, 'password_changed', 'security:'.$i);
        }
        app(MemberNotifier::class)->record($other, 'password_changed', 'other:security');
        $old = DB::table('member_notifications')->where('recipient_id', $owner->id)->orderBy('id')->value('id');
        DB::table('member_notifications')->where('id', $old)->update(['created_at' => now()->subDays(10)]);

        $this->actingAs($owner)->get(route('member.notifications', ['per_page' => 10]))->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 11 && $items->count() === 10);
        $this->get(route('member.notifications', ['per_page' => 10, 'page' => 2]))->assertOk()->assertViewHas('items', fn ($items) => $items->count() === 1);
        $this->get(route('member.notifications', ['q' => 'Your account password']))->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 11);
        $this->get(route('member.notifications', ['sort' => 'oldest']))->assertOk()->assertViewHas('items', fn ($items) => $items->first()->id === $old);
        $this->get(route('member.notifications', ['tab' => 'account', 'category' => 'account', 'status' => 'unread', 'date' => '7days', 'q' => 'password', 'sort' => 'oldest', 'per_page' => 10]))
            ->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 10 && $items->count() === 10);
        $this->get(route('member.notifications', ['date' => '7days']))->assertOk()->assertSee('10 results');
        $this->get(route('member.notifications', ['date' => 'custom', 'from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 10);
        $this->get(route('member.notifications', ['date' => 'custom', 'from' => '2026-12-20', 'to' => '2026-12-19']))->assertSessionHasErrors('to');
        $this->get(route('member.notifications', ['tab' => 'interactions']))->assertOk()->assertSee('0 results');
        $this->get(route('member.notifications.feed'))->assertJsonPath('unread', 11);
        DB::table('member_notifications')->where('id', $old)->update(['read_at' => now()]);
        $this->get(route('member.notifications', ['status' => 'read']))->assertViewHas('items', fn ($items) => $items->total() === 1);
        $this->get(route('member.notifications', ['status' => 'unread']))->assertViewHas('items', fn ($items) => $items->total() === 10);

        (new MemberProfileDetails)->forceFill(['user_id' => $owner->id, 'data' => ['notifications' => ['new_interest' => false]]])->save();
        app(MemberNotifier::class)->record($owner, 'interest_received', 'interest:disabled', '1', $other->id);
        $this->assertDatabaseMissing('member_notifications', ['recipient_id' => $owner->id, 'dedupe_key' => 'interest:disabled']);
    }

    public function test_rolled_back_domain_transaction_has_no_notification(): void
    {
        $owner = User::factory()->create();
        try {
            DB::transaction(function () use ($owner): void {
                app(MemberNotifier::class)->record($owner, 'password_changed', 'security:rollback');
                throw new \RuntimeException('Synthetic rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertDatabaseCount('member_notifications', 0);
    }

    public function test_resubmission_notice_moves_from_action_required_to_completed_after_status_changes(): void
    {
        $owner = User::factory()->create();
        $id = DB::table('identity_verifications')->insertGetId([
            'user_id' => $owner->id,
            'method' => 'cnic',
            'status' => 'resubmission',
            'consented_at' => now(),
            'consent_version' => 'test',
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(MemberNotifier::class)->record($owner, 'identity_resubmission', 'identity:resubmission:'.$id, (string) $id);
        $item = DB::table('member_notifications')->where('recipient_id', $owner->id)->first();
        $this->assertSame('action_required', app(NotificationCatalog::class)->actionState($item));
        $this->actingAs($owner)->get(route('member.notifications', ['status' => 'action_required']))->assertViewHas('items', fn ($items) => $items->total() === 1);

        DB::table('identity_verifications')->where('id', $id)->update(['status' => 'pending']);
        $this->assertSame('action_completed', app(NotificationCatalog::class)->actionState($item));
        $this->get(route('member.notifications', ['status' => 'action_required']))->assertViewHas('items', fn ($items) => $items->total() === 0);
        $this->get(route('member.notifications', ['status' => 'action_completed']))->assertViewHas('items', fn ($items) => $items->total() === 1);
    }

    public function test_preview_privileges_and_other_roles_do_not_open_the_normal_member_inbox(): void
    {
        $agent = User::factory()->create(['role' => Role::Agent]);
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($agent)->get(route('member.notifications'))->assertForbidden();
        $this->get(route('member.notifications.feed'))->assertForbidden();
        $this->actingAs($unverified)->get(route('member.notifications'))->assertRedirect(route('verification.notice'));
    }

    public function test_notification_copy_has_matching_english_and_urdu_keys(): void
    {
        $english = require lang_path('en/notifications.php');
        $urdu = require lang_path('ur/notifications.php');
        $this->assertEqualsCanonicalizing(array_keys(Arr::dot($english)), array_keys(Arr::dot($urdu)));
    }

    public function test_temporary_notification_database_failure_shows_retry_without_exposing_sql(): void
    {
        $owner = User::factory()->create();
        DB::listen(function ($query): void {
            if (str_contains($query->sql, 'member_notifications')) {
                throw new QueryException('sqlite', 'private notification SQL', [], new \RuntimeException('database unavailable'));
            }
        });

        $this->actingAs($owner)->get(route('member.notifications'))
            ->assertStatus(503)->assertSee('Notifications could not be loaded.')
            ->assertSee('Try again')->assertDontSee('private notification SQL');
        $this->get(route('member.notifications.feed'))
            ->assertStatus(503)->assertJsonPath('message', __('notifications.refresh_failed'))
            ->assertDontSee('private notification SQL');
    }

    public function test_owned_notification_with_removed_source_shows_unavailable_state(): void
    {
        $owner = User::factory()->create();
        $sourceId = DB::table('identity_verifications')->insertGetId([
            'user_id' => $owner->id,
            'method' => 'cnic',
            'status' => 'pending',
            'consented_at' => now(),
            'consent_version' => 'test',
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(MemberNotifier::class)->record($owner, 'identity_submitted', 'identity:submitted:'.$sourceId, (string) $sourceId);
        $notificationId = DB::table('member_notifications')->where('recipient_id', $owner->id)->value('id');
        DB::table('identity_verifications')->where('id', $sourceId)->delete();

        $this->actingAs($owner)->get(route('member.notifications.show', $notificationId))
            ->assertOk()->assertSee(__('notifications.unavailable'))
            ->assertDontSee(__('notifications.events.identity_submitted.body'));
        $this->get(route('member.notifications'))->assertViewHas('items', fn ($items) => $items->total() === 0);
    }
}

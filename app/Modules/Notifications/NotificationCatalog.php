<?php

namespace App\Modules\Notifications;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticSearchAccess;
use Illuminate\Support\Facades\DB;

final class NotificationCatalog
{
    /** Only events connected to current, authorized application workflows are listed here. */
    public const EVENTS = [
        'interest_received' => ['interactions', 'normal', 'new_interest', 'discovery.interests', 'interest'],
        'interest_accepted' => ['interactions', 'normal', 'mutual_match', 'discovery.interests', 'interest'],
        'photo_requested' => ['interactions', 'normal', 'photo_access', 'discovery.photo-requests', 'photo'],
        'photo_approved' => ['interactions', 'normal', 'photo_access', 'discovery.photo-requests', 'photo'],
        'photo_declined' => ['interactions', 'normal', 'photo_access', 'discovery.photo-requests', 'photo'],
        'identity_submitted' => ['account', 'normal', null, 'member.identity-verification', 'identity'],
        'identity_under_review' => ['account', 'normal', null, 'member.identity-verification', 'identity'],
        'identity_approved' => ['account', 'normal', null, 'member.identity-verification', 'identity'],
        'identity_rejected' => ['account', 'high', null, 'member.identity-verification', 'identity'],
        'identity_resubmission' => ['account', 'high', null, 'member.identity-verification', 'identity'],
        'identity_revoked' => ['account', 'high', null, 'member.identity-verification', 'identity'],
        'photo_review_approved' => ['account', 'normal', null, 'profile.edit', 'profile_photo'],
        'photo_review_rejected' => ['account', 'normal', null, 'profile.edit', 'profile_photo'],
        'photo_review_revoked' => ['account', 'high', null, 'profile.edit', 'profile_photo'],
        'password_changed' => ['account', 'high', null, 'settings.edit', null],
        'payment_submitted' => ['membership', 'normal', null, 'member.payments', 'payment_order'],
        'payment_approved' => ['membership', 'normal', null, 'member.payments', 'payment_order'],
        'payment_rejected' => ['membership', 'high', null, 'member.payments', 'payment_order'],
    ];

    public static function definition(string $event): ?array
    {
        return self::EVENTS[$event] ?? null;
    }

    public function visible(User $recipient, object $item): bool
    {
        if ((int) $item->recipient_id !== (int) $recipient->id) {
            return false;
        }
        $definition = self::definition($item->event);
        if (! $definition || $item->source_type !== $definition[4] || $item->category !== $definition[0]) {
            return false;
        }
        if (in_array($item->event, ['interest_received', 'interest_accepted', 'photo_requested', 'photo_approved', 'photo_declined'], true)) {
            if (! $item->actor_id || ! $item->source_id) {
                return false;
            }
            $source = $item->source_type === 'interest' ? 'member_interest_requests' : 'member_photo_access_requests';
            $row = DB::table($source)->where('id', $item->source_id)->first();
            if (! $row) {
                return false;
            }
            $recipientIsTarget = in_array($item->event, ['interest_received', 'photo_requested'], true);
            $recipientColumn = $item->source_type === 'interest' ? ($recipientIsTarget ? 'recipient_id' : 'sender_id') : ($recipientIsTarget ? 'owner_id' : 'requester_id');
            $actorColumn = $item->source_type === 'interest' ? ($recipientIsTarget ? 'sender_id' : 'recipient_id') : ($recipientIsTarget ? 'requester_id' : 'owner_id');
            if ((int) $row->{$recipientColumn} !== (int) $recipient->id || (int) $row->{$actorColumn} !== (int) $item->actor_id) {
                return false;
            }

            $actor = User::query()->find($item->actor_id);
            if (! $actor || ! app(SyntheticSearchAccess::class)->candidateAllowed($recipient, $actor)) {
                return false;
            }
            $index = DB::table('profile_search_index')->where('user_id', $actor->id)->first();

            return $index && app(ProfileSearchIndex::class)->isCurrent($actor, $index);
        }
        if (str_starts_with($item->event, 'identity_')) {
            return DB::table('identity_verifications')->where('id', $item->source_id)->where('user_id', $recipient->id)->exists();
        }
        if (str_starts_with($item->event, 'payment_')) {
            return DB::table('payment_orders')->where('id', $item->source_id)->where('user_id', $recipient->id)->exists();
        }
        if (str_starts_with($item->event, 'photo_review_')) {
            return DB::table('member_profile_photos')->where('id', $item->source_id)->where('user_id', $recipient->id)->exists();
        }

        return $item->event === 'password_changed';
    }

    public function destination(User $recipient, object $item): ?string
    {
        if (! $this->visible($recipient, $item)) {
            return null;
        }
        $definition = self::definition($item->event);
        if (! $definition) {
            return null;
        }

        if (str_starts_with($item->event, 'payment_')) {
            $reference = DB::table('payment_orders')->where('id', $item->source_id)->value('reference');

            return $reference ? route('member.payments.order', $reference) : route('member.payments');
        }

        return $definition[3] === 'settings.edit'
            ? route('settings.edit', ['section' => 'security'])
            : route($definition[3]);
    }

    public function actionState(object $item): string
    {
        if ($item->event === 'payment_rejected') {
            return DB::table('payment_orders')->where('id', $item->source_id)->value('status') === 'rejected' ? 'action_required' : 'action_completed';
        }
        if ($item->event === 'identity_resubmission') {
            return DB::table('identity_verifications')->where('id', $item->source_id)->value('status') === 'resubmission' ? 'action_required' : 'action_completed';
        }
        if (in_array($item->event, ['interest_accepted', 'photo_approved', 'photo_declined', 'identity_approved', 'identity_rejected', 'photo_review_approved', 'photo_review_rejected'], true)) {
            return 'action_completed';
        }
        if (! in_array($item->event, ['interest_received', 'photo_requested'], true)) {
            return 'no_action_required';
        }
        $table = $item->event === 'interest_received' ? 'member_interest_requests' : 'member_photo_access_requests';
        $status = DB::table($table)->where('id', $item->source_id)->value('status');

        return $status === 'pending' ? 'action_required' : 'action_completed';
    }

    public function actionLabel(string $event): string
    {
        return match ($event) {
            'interest_received' => 'review_interest',
            'interest_accepted' => 'view_interests',
            'photo_requested' => 'review_photo_request',
            'photo_approved', 'photo_declined' => 'view_photo_requests',
            'password_changed' => 'security_settings',
            'payment_submitted', 'payment_approved', 'payment_rejected' => 'view_payment',
            default => str_starts_with($event, 'identity_') ? 'view_verification' : 'view_profile',
        };
    }
}

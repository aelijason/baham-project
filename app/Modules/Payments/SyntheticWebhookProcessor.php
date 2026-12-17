<?php

namespace App\Modules\Payments;

use App\Modules\Payments\Contracts\SandboxWebhookVerifier;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Simulates processing in automated tests only; does not verify or fulfill payments. */
final class SyntheticWebhookProcessor
{
    public function __construct(private SandboxWebhookVerifier $verifier) {}

    public function process(string $payload, string $signature): string
    {
        abort_unless(app()->environment('testing'), 403);
        $event = $this->verifier->verify($payload, $signature);
        Validator::make(['event' => $event->eventId, 'order' => $event->orderId, 'amount' => $event->amountMinor, 'currency' => $event->currency], [
            'event' => ['required', 'uuid'], 'order' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
        ])->validate();
        $eventKey = strtolower($event->eventId);
        $fingerprint = hash('sha256', json_encode([$event->orderId, $event->amountMinor, $event->currency], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($event, $eventKey, $fingerprint) {
            $order = DB::table('synthetic_payment_orders')->where('id', $event->orderId)->lockForUpdate()->first();
            if (! $order || (int) $order->amount_minor !== $event->amountMinor || $order->currency !== $event->currency || ! in_array($order->fixture_state, ['fixture_only', 'fixture_processed'], true)) {
                throw new DomainException('The synthetic event does not match an eligible fixture order.');
            }
            $previous = DB::table('synthetic_webhook_events')->where('event_key', $eventKey)->first();
            if ($previous) {
                if (! hash_equals($previous->fingerprint, $fingerprint)) {
                    throw new DomainException('The synthetic event key was reused with different details.');
                }

                return 'duplicate';
            }
            DB::table('synthetic_webhook_events')->insert(['event_key' => $eventKey, 'order_id' => $order->id, 'fingerprint' => $fingerprint, 'created_at' => now()]);
            if ($order->fixture_state === 'fixture_processed') {
                return 'already_processed';
            }
            DB::table('synthetic_payment_records')->insert(['order_id' => $order->id, 'amount_minor' => $event->amountMinor, 'currency' => $event->currency, 'fixture_state' => 'fixture_processed', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('synthetic_payment_orders')->where('id', $order->id)->update(['fixture_state' => 'fixture_processed', 'updated_at' => now()]);

            return 'processed';
        });
    }
}

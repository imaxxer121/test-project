<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Commit intake, delivery history and the scheduled job as one unit.
 *
 * @phpstan-type Payment array{id: string, type: string, payment_reference: string, amount_cents: int, currency: string, scenario: string}
 */
final class WebhookInbox
{
    /**
     * Insert the event once, retaining the outcome of every signed delivery.
     *
     * @param  Payment  $payment
     */
    public function accept(string $account, array $payment): DeliveryOutcome
    {
        $start = hrtime(true);

        return DB::transaction(function () use ($account, $payment, $start): DeliveryOutcome {
            [$event, $outcome] = $this->reserve($account, $payment);
            $event->increment('received_count');
            $path = route('api.v1.webhooks.demo.deliveries.store', ['account' => $account], false);
            $attempt = WebhookHttpLog::begin($event, $path, false);
            WebhookHttpLog::finish($attempt, $outcome->httpStatus(), $outcome->value,
                (int) ((hrtime(true) - $start) / 1_000_000), $outcome === DeliveryOutcome::Conflict ? 'conflict' : null);

            WebhookActivity::record($event->id, 'delivery', $outcome->value);

            if ($outcome === DeliveryOutcome::Accepted) {
                ProcessWebhookJob::enqueue($event->id, $event->generation);
            }

            return $outcome;
        }, attempts: 3);
    }

    /**
     * Share one unique key between signed deliveries and operator-created events.
     * The caller owns the surrounding transaction and decides how to start processing.
     *
     * @param  Payment  $payment
     * @return array{WebhookEvent, DeliveryOutcome}
     */
    public function reserve(string $account, array $payment): array
    {
        $record = [
            'type' => $payment['type'],
            'payment_reference' => $payment['payment_reference'],
            'amount_cents' => $payment['amount_cents'],
            'currency' => $payment['currency'],
            'scenario' => $payment['scenario'],
        ];
        $fingerprint = hash('sha256', json_encode($record, JSON_THROW_ON_ERROR));
        $key = ['source' => 'demo', 'account' => $account, 'external_id' => $payment['id']];
        $inserted = DB::table('webhook_events')->insertOrIgnore($key + $record + [
            'fingerprint' => $fingerprint,
            'status' => WebhookStatus::Pending->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $event = WebhookEvent::query()->where($key)->lockForUpdate()->firstOrFail();
        $outcome = match (true) {
            $inserted === 1 => DeliveryOutcome::Accepted,
            $event->fingerprint === $fingerprint => DeliveryOutcome::Duplicate,
            default => DeliveryOutcome::Conflict,
        };

        return [$event, $outcome];
    }
}

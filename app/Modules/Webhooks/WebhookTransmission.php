<?php

namespace App\Modules\Webhooks;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Queue notifications independently of the synthetic payment ledger.
 */
final class WebhookTransmission
{
    /**
     * Accept only a configured local origin. Requests cannot specify a destination.
     */
    public static function enabled(string $account): bool
    {
        return config('webhooks.delivery_enabled')
            && strlen((string) (config('webhooks.accounts')[$account] ?? '')) >= 32
            && preg_match('~\Ahttp://(?:nginx|127\.0\.0\.1|localhost)(?::[0-9]{1,5})?\z~', (string) config('webhooks.demo_origin')) === 1;
    }

    /**
     * Called inside the same transaction that commits the payment.
     */
    public function afterProcessing(WebhookEvent $event): void
    {
        if (self::enabled($event->account)) {
            $this->queue($event);
        }
    }

    /**
     * Reject stale confirmations even after a very fast worker has finished.
     */
    public function redeliver(string $account, int $id, int $generation, int $actor): bool
    {
        return DB::transaction(function () use ($account, $id, $generation, $actor): bool {
            $event = WebhookEvent::query()->where('account', $account)->lockForUpdate()->findOrFail($id);
            if (!self::enabled($account) || $event->archived_at !== null || $event->status !== WebhookStatus::Processed
                || $event->delivery_status === TransmissionStatus::Pending || $event->delivery_generation !== $generation) {
                return false;
            }
            $this->queue($event, $actor);

            return true;
        }, attempts: 3);
    }

    /**
     * Persist the outbox state and database job atomically.
     */
    private function queue(WebhookEvent $event, ?int $actor = null): void
    {
        $event->delivery_generation++;
        $event->delivery_attempt = 0;
        $event->delivery_status = TransmissionStatus::Pending;
        $event->save();
        WebhookActivity::record($event->id, $actor === null ? 'notification' : 'redelivery', 'queued',
            $event->delivery_generation, actorId: $actor);
        Bus::dispatch(new DeliverWebhookJob($event->id, $event->delivery_generation)->onConnection('webhooks')->beforeCommit());
    }

    /**
     * Reserve under lock, release the transaction before I/O, then reconcile the same attempt.
     */
    public function send(int $id, int $generation, int $attempt, int $limit): bool
    {
        $claim = DB::transaction(function () use ($id, $generation, $attempt): ?array {
            $event = $this->pending($id, $generation);
            if ($event === null || $attempt <= $event->delivery_attempt) {
                return null;
            }
            $this->closeAbandonedAttempts($id);
            if (!self::enabled($event->account)) {
                $this->settle($event, TransmissionStatus::Failed, 'receiver_disabled');

                return null;
            }
            $url = config('webhooks.demo_origin').route('api.v1.webhooks.demo.receiver', ['account' => $event->account], false);
            $event->delivery_attempt = $attempt;
            $event->save();

            return [$event, $url, WebhookHttpLog::begin($event, $url, true)];
        }, attempts: 3);

        if ($claim === null) {
            return false;
        }
        [$event, $url, $uuid] = $claim;
        $body = json_encode([
            'id' => $event->external_id, 'type' => $event->type->value,
            'amount_cents' => $event->amount_cents, 'currency' => $event->currency,
        ], JSON_THROW_ON_ERROR);
        $secret = DemoSignature::receiverKey(config('webhooks.accounts')[$event->account]);
        $timestamp = (string) now()->timestamp;
        $start = hrtime(true);
        try {
            $response = Http::withoutRedirecting()->withOptions(['proxy' => ''])->acceptJson()->connectTimeout(2)->timeout(5)
                ->withHeaders([
                    'Idempotency-Key' => hash('sha256', $event->source.':'.$event->account.':'.$event->external_id),
                    'X-Attempt-Id' => $uuid,
                    'X-Webhook-Timestamp' => $timestamp,
                    'X-Webhook-Signature' => DemoSignature::sign($timestamp, $body, $secret),
                ])->withBody($body, 'application/json')->post($url);
            $status = $response->status();
            $outcome = $response->json('outcome');
            $success = $response->successful() && in_array($outcome, ['accepted', 'duplicate'], true);
            $transient = $response->serverError() || in_array($status, [408, 425, 429], true);
            $error = $success ? null : ($response->successful() ? 'invalid_response' : 'http_'.$status);
        } catch (ConnectionException) {
            $status = $outcome = null;
            $transient = true;
            $error = 'connection_or_timeout';
        }
        $duration = (int) ((hrtime(true) - $start) / 1_000_000);

        return DB::transaction(function () use ($id, $generation, $attempt, $limit, $uuid, $duration, $status, $outcome, $transient, $error): bool {
            $event = $this->pending($id, $generation);
            if ($event === null || $event->delivery_attempt !== $attempt) {
                return false;
            }
            WebhookHttpLog::finish($uuid, $status, $outcome, $duration, $error);
            $state = match (true) {
                $error === null => TransmissionStatus::Delivered,
                $transient && $attempt < $limit => TransmissionStatus::Pending,
                default => TransmissionStatus::Failed,
            };
            $this->settle($event, $state, $error);

            return $state === TransmissionStatus::Pending;
        }, attempts: 3);
    }

    /**
     * Release the operator controls after an exhausted worker lease.
     */
    public function abandon(int $id, int $generation): void
    {
        DB::transaction(function () use ($id, $generation): void {
            $event = $this->pending($id, $generation);
            if ($event !== null) {
                $this->closeAbandonedAttempts($id);
                $this->settle($event, TransmissionStatus::Failed, 'worker_interrupted');
            }
        }, attempts: 3);
    }

    /**
     * Fence late workers using the delivery generation.
     */
    private function pending(int $id, int $generation): ?WebhookEvent
    {
        return WebhookEvent::query()->whereNull('archived_at')
            ->where('delivery_status', TransmissionStatus::Pending->value)
            ->where('delivery_generation', $generation)
            ->where('status', WebhookStatus::Processed->value)
            ->lockForUpdate()->find($id);
    }

    /**
     * An interrupted request can have reached the receiver. Preserve that uncertainty.
     */
    private function closeAbandonedAttempts(int $id): void
    {
        DB::table('webhook_http_log')->where('webhook_event_id', $id)
            ->where('direction', 'outbound')->whereNull('duration_ms')->whereNull('error_code')
            ->update(['error_code' => 'worker_interrupted']);
    }

    /**
     * Store the outcome without altering the payment status.
     */
    private function settle(WebhookEvent $event, TransmissionStatus $status, ?string $error): void
    {
        $event->delivery_status = $status;
        $event->save();
        WebhookActivity::record($event->id, 'notification', $status === TransmissionStatus::Pending ? 'retry_scheduled' : $status->value,
            $event->delivery_generation, $event->delivery_attempt, $error);
    }
}

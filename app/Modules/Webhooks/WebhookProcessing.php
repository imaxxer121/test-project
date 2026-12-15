<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Coordinate processing and retries against the locked event state.
 */
final class WebhookProcessing
{
    /**
     * Use the local ledger handler for demo payments.
     */
    public function __construct(private readonly RecordDemoPayment $payments, private readonly WebhookTransmission $delivery) {}

    /**
     * Return whether the worker should release the job for another attempt.
     */
    public function process(int $id, int $generation, int $attempt, int $limit): bool
    {
        return DB::transaction(function () use ($id, $generation, $attempt, $limit): bool {
            $event = $this->pendingEvent($id, $generation);
            if ($event === null) {
                return false;
            }

            if ($event->scenario->fails($generation, $attempt)) {
                $this->saveFailure($event, $attempt, $limit, 'demo_dependency_unavailable');

                return $attempt < $limit;
            }

            $this->complete($event, $attempt);

            return false;
        }, attempts: 3);
    }

    /**
     * Complete the locked event inside the caller's transaction. Manual processing
     * shares the exact same ledger entry and outbound delivery as the worker.
     */
    public function complete(WebhookEvent $event, ?int $attempt = null): void
    {
        match ($event->type) {
            WebhookType::PaymentSucceeded => $this->payments->handle($event),
        };
        $event->status = WebhookStatus::Processed;
        $event->last_error = null;
        $event->processed_at = now();
        $event->save();
        WebhookActivity::record($event->id, 'processing', 'processed', $event->generation, $attempt);
        $this->delivery->afterProcessing($event);
    }

    /**
     * Record unexpected failures after the processing transaction rolls back.
     */
    public function recordFailure(int $id, int $generation, int $attempt, int $limit): void
    {
        DB::transaction(function () use ($id, $generation, $attempt, $limit): void {
            $event = $this->pendingEvent($id, $generation);
            if ($event !== null) {
                $this->saveFailure($event, $attempt, $limit, 'processing_unavailable');
            }
        }, attempts: 3);
    }

    /**
     * Skip jobs from old generations and transactions already committed.
     */
    private function pendingEvent(int $id, int $generation): ?WebhookEvent
    {
        return WebhookEvent::query()
            ->whereNull('archived_at')
            ->where('generation', $generation)
            ->where('status', WebhookStatus::Pending->value)
            ->lockForUpdate()
            ->find($id);
    }

    /**
     * Persist a safe error code and the retry decision.
     */
    private function saveFailure(WebhookEvent $event, int $attempt, int $limit, string $error): void
    {
        $event->status = $attempt >= $limit ? WebhookStatus::Failed : WebhookStatus::Pending;
        $event->last_error = $error;
        $event->save();
        WebhookActivity::record(
            $event->id,
            'processing',
            $event->status === WebhookStatus::Failed ? 'failed' : 'retry_scheduled',
            $event->generation,
            $attempt,
            $error,
        );
    }
}

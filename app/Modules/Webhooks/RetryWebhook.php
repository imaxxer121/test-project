<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Start a new processing generation after an authorized operator action.
 */
final class RetryWebhook
{
    /**
     * Queue and audit a manual retry only while the event is failed.
     */
    public function handle(string $account, int $id, int $actorId): bool
    {
        return DB::transaction(function () use ($account, $id, $actorId): bool {
            $event = WebhookEvent::query()->where('account', $account)->lockForUpdate()->findOrFail($id);
            if ($event->archived_at !== null || $event->status !== WebhookStatus::Failed) {
                return false;
            }

            $event->status = WebhookStatus::Pending;
            $event->generation++;
            $event->last_error = null;
            $event->save();
            WebhookActivity::record($id, 'manual_retry', 'queued', $event->generation, actorId: $actorId);
            ProcessWebhookJob::enqueue($id, $event->generation);

            return true;
        }, attempts: 3);
    }
}

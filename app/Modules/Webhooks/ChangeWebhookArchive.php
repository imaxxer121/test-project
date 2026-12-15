<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Keep the original idempotency key and ledger intact in both views.
 */
final class ChangeWebhookArchive
{
    /**
     * Archive only settled work. Restoring the record never queues a payment.
     */
    public function handle(string $account, int $id, int $actor, bool $archive): bool
    {
        return DB::transaction(function () use ($account, $id, $actor, $archive): bool {
            $event = WebhookEvent::query()->where('account', $account)->lockForUpdate()->findOrFail($id);
            if ($archive === ($event->archived_at !== null) || $event->status === WebhookStatus::Pending
                || $event->delivery_status === TransmissionStatus::Pending) {
                return false;
            }
            $event->archived_at = $archive ? now() : null;
            $event->save();
            WebhookActivity::record($id, 'archive', $archive ? 'archived' : 'restored', actorId: $actor);

            return true;
        }, attempts: 3);
    }
}

<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Persist bounded, non-sensitive diagnostic records for an event.
 */
final class WebhookActivity
{
    /**
     * Record an attempt or an operator action in the caller's transaction.
     */
    public static function record(
        int $eventId,
        string $kind,
        string $outcome,
        ?int $generation = null,
        ?int $attempt = null,
        ?string $error = null,
        ?int $actorId = null,
    ): void {
        DB::table('webhook_activity')->insert([
            'webhook_event_id' => $eventId,
            'kind' => $kind,
            'outcome' => $outcome,
            'generation' => $generation,
            'attempt' => $attempt,
            'error_code' => $error,
            'actor_id' => $actorId,
            'created_at' => now(),
        ]);
    }
}

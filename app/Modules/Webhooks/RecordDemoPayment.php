<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Write the synthetic side effect using the inbox transaction.
 */
final class RecordDemoPayment
{
    /**
     * Add one local ledger row. The event ID is the ledger's primary key.
     */
    public function handle(WebhookEvent $event): void
    {
        DB::table('webhook_demo_payments')->insert([
            'webhook_event_id' => $event->id,
            'payment_reference' => $event->payment_reference,
            'amount_cents' => $event->amount_cents,
            'currency' => $event->currency,
            'created_at' => now(),
        ]);
    }
}

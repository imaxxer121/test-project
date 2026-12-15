<?php

namespace App\Modules\Webhooks;

use Illuminate\Database\Eloquent\Model;

/**
 * The durable inbox record for a single upstream event.
 */
final class WebhookEvent extends Model
{
    /**
     * Cast the stored state and timestamps for the processor and support API.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WebhookType::class,
            'status' => WebhookStatus::class,
            'scenario' => DemoScenario::class,
            'generation' => 'integer',
            'amount_cents' => 'integer',
            'processed_at' => 'datetime',
            'archived_at' => 'datetime',
            'delivery_status' => TransmissionStatus::class,
            'delivery_generation' => 'integer',
            'delivery_attempt' => 'integer',
            'received_count' => 'integer',
        ];
    }
}

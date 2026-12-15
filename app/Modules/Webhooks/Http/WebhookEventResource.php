<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expose the support fields of an event.
 *
 * @mixin WebhookEvent
 */
final class WebhookEventResource extends JsonResource
{
    /**
     * Include only fields needed to diagnose a delivery.
     *
     * @return array{id: int, event_id: string, type: string, status: string, generation: int, last_error: ?string, received_at: string, processed_at: ?string, archived_at: ?string, delivery_status: ?string, delivery_generation: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->external_id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'generation' => $this->generation,
            'last_error' => $this->last_error,
            'received_at' => $this->created_at->toISOString(),
            'processed_at' => $this->processed_at?->toISOString(),
            'archived_at' => $this->archived_at?->toISOString(),
            'delivery_status' => $this->delivery_status?->value,
            'delivery_generation' => $this->delivery_generation,
        ];
    }
}

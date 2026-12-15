<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\WebhookInbox;
use Illuminate\Http\JsonResponse;
use PDOException;

/**
 * Acknowledge a delivery only after the inbox transaction commits.
 */
final class DemoDeliveryController
{
    /**
     * Accept, deduplicate or flag a conflicting synthetic event.
     */
    public function __invoke(DemoDeliveryRequest $request, string $account, WebhookInbox $inbox): JsonResponse
    {
        try {
            $outcome = $inbox->accept($account, $request->validated('event'));
        } catch (PDOException) {
            return response()->json(['message' => 'Webhook storage is unavailable.'], 503)
                ->header('Retry-After', '5');
        }

        return response()->json(['outcome' => $outcome->value], $outcome->httpStatus());
    }
}

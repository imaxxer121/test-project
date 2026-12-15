<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\ManageWebhookEvents;
use App\Modules\Webhooks\WebhookStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Operator actions for a single authorized support account.
 */
final class ManageWebhookController
{
    /**
     * Create a local demo event without pretending it was delivered over HTTP.
     */
    public function store(CreateWebhookRequest $request, string $account, ManageWebhookEvents $events): JsonResponse
    {
        $event = $events->create($account, $request->validated(), $request->user()->id);
        abort_if($event === null, 409, 'That event ID is already in use.');

        return (new WebhookEventResource($event))->response()->setStatusCode(201);
    }

    /**
     * Require the state seen by the operator to guard against a concurrent worker.
     */
    public function status(Request $request, string $account, int $event, ManageWebhookEvents $events): JsonResponse
    {
        $input = $request->validate([
            'status' => ['required', Rule::enum(WebhookStatus::class)],
            'expected_status' => ['required', Rule::enum(WebhookStatus::class)],
            'generation' => ['required', 'integer:strict', 'min:1'],
        ]);

        $expected = WebhookStatus::from($input['expected_status']);
        if ($expected === WebhookStatus::Failed) {
            Gate::authorize('retry-webhooks', $account);
        }

        $updated = $events->changeStatus(
            $account, $event, $expected, $input['generation'], WebhookStatus::from($input['status']), $request->user()->id,
        );
        abort_if($updated === null, 409, 'The event has changed or this transition is unavailable.');

        return (new WebhookEventResource($updated))->response();
    }
}

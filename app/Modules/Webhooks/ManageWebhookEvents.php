<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;

/**
 * Create and edit synthetic events through the same inbox and payment handler.
 */
final readonly class ManageWebhookEvents
{
    /**
     * Share the worker's transactional completion path.
     */
    public function __construct(private WebhookInbox $inbox, private WebhookProcessing $processing) {}

    /**
     * Never replace an existing event, including archived IDs.
     *
     * @param  array{event_id:string, amount_cents:int, currency:string, status?:string}  $input
     */
    public function create(string $account, array $input, int $actor): ?WebhookEvent
    {
        return DB::transaction(function () use ($account, $input, $actor): ?WebhookEvent {
            [$event, $outcome] = $this->inbox->reserve($account, [
                'id' => $input['event_id'],
                'type' => WebhookType::PaymentSucceeded->value,
                'payment_reference' => 'pay_'.$input['event_id'],
                'amount_cents' => $input['amount_cents'],
                'currency' => $input['currency'],
                'scenario' => DemoScenario::Normal->value,
            ]);
            if ($outcome !== DeliveryOutcome::Accepted) {
                return null;
            }

            $status = WebhookStatus::from($input['status'] ?? WebhookStatus::Pending->value);
            WebhookActivity::record($event->id, 'manual_create', $status->value, $event->generation, actorId: $actor);

            return $this->apply($event, $status);
        }, attempts: 3);
    }

    /**
     * Compare the snapshot after acquiring the lock, before recording any action.
     */
    public function changeStatus(
        string $account,
        int $id,
        WebhookStatus $expected,
        int $generation,
        WebhookStatus $target,
        int $actor,
    ): ?WebhookEvent {
        return DB::transaction(function () use ($account, $id, $expected, $generation, $target, $actor): ?WebhookEvent {
            $event = WebhookEvent::query()->where('account', $account)->lockForUpdate()->findOrFail($id);
            if ($event->archived_at !== null || $event->status === WebhookStatus::Processed
                || $event->status !== $expected || $event->generation !== $generation || $expected === $target) {
                return null;
            }

            if ($expected === WebhookStatus::Failed) {
                $event->generation++;
            }
            WebhookActivity::record($id, 'manual_status', $expected->value.'_to_'.$target->value,
                $event->generation, actorId: $actor);

            return $this->apply($event, $target);
        }, attempts: 3);
    }

    /**
     * A failed event blocks any outstanding jobs. Requeueing starts a new generation.
     */
    private function apply(WebhookEvent $event, WebhookStatus $target): WebhookEvent
    {
        if ($target === WebhookStatus::Processed) {
            $this->processing->complete($event);

            return $event;
        }

        $event->status = $target;
        $event->last_error = $target === WebhookStatus::Failed ? 'marked_failed_by_operator' : null;
        $event->save();
        if ($target === WebhookStatus::Pending) {
            ProcessWebhookJob::enqueue($event->id, $event->generation);
        }

        return $event;
    }
}

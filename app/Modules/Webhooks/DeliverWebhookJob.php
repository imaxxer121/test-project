<?php

namespace App\Modules\Webhooks;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Retry only transient HTTP failures for one requested delivery generation.
 */
final class DeliverWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 12;

    /**
     * Never serialize credentials or payloads into the queue.
     */
    public function __construct(public readonly int $eventId, public readonly int $generation) {}

    /**
     * Back off after transport errors and unexpected worker restarts.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [2, 6];
    }

    /**
     * An explicit release consumes a queue attempt just like a failed job.
     */
    public function handle(WebhookTransmission $delivery): void
    {
        if ($delivery->send($this->eventId, $this->generation, $this->attempts(), $this->tries)) {
            $this->release($this->backoff()[$this->attempts() - 1]);
        }
    }

    /**
     * Settle an abandoned job when Laravel exhausts its attempts.
     */
    public function failed(): void
    {
        app(WebhookTransmission::class)->abandon($this->eventId, $this->generation);
    }
}

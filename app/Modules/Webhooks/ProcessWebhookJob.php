<?php

namespace App\Modules\Webhooks;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Throwable;

/**
 * Run a specific generation with bounded Laravel queue retries.
 */
final class ProcessWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 15;

    /**
     * Serialize only the internal event identity and generation.
     */
    public function __construct(public readonly int $eventId, public readonly int $generation) {}

    /**
     * Insert the queue row on the same database connection as the inbox.
     */
    public static function enqueue(int $eventId, int $generation): void
    {
        Bus::dispatch(new self($eventId, $generation)->onConnection('webhooks')->beforeCommit());
    }

    /**
     * Space out automatic retries after timeouts or transient failures.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [1, 3];
    }

    /**
     * Run the handler and release controlled failures with the same retry schedule.
     */
    public function handle(WebhookProcessing $processing): void
    {
        $attempt = $this->attempts();

        try {
            $retry = $processing->process($this->eventId, $this->generation, $attempt, $this->tries);
        } catch (Throwable $exception) {
            $processing->recordFailure($this->eventId, $this->generation, $attempt, $this->tries);

            throw $exception;
        }

        if ($retry) {
            $this->release($this->backoff()[$attempt - 1]);
        }
    }

    /**
     * Expose exhausted jobs even when the worker died before handle completed.
     */
    public function failed(): void
    {
        app(WebhookProcessing::class)->recordFailure($this->eventId, $this->generation, $this->tries, $this->tries);
    }
}

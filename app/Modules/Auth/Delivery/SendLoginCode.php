<?php

namespace App\Modules\Auth\Delivery;

/**
 * Dispatch a sign-in code using the configured delivery adapter.
 */
final class SendLoginCode
{
    public function __construct(private readonly LoginCodeChannel $channel) {}

    public function handle(LoginCodeRequested $event): void
    {
        $this->channel->sendCode($event->recipient, $event->code);
    }
}

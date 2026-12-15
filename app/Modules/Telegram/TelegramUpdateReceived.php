<?php

namespace App\Modules\Telegram;

/**
 * A bot update ready to be handled by application subscribers.
 */
final readonly class TelegramUpdateReceived
{
    /**
     * @param  array{update_id: int, ...<string, mixed>}  $update
     */
    public function __construct(public array $update) {}
}

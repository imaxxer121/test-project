<?php

namespace App\Modules\Webhooks;

/**
 * Disposition of one validly signed delivery.
 */
enum DeliveryOutcome: string
{
    case Accepted = 'accepted';
    case Duplicate = 'duplicate';
    case Conflict = 'conflict';

    /**
     * Keep the log and the wire response consistent.
     */
    public function httpStatus(): int
    {
        return match ($this) {
            self::Accepted => 202,
            self::Duplicate => 200,
            self::Conflict => 409,
        };
    }
}

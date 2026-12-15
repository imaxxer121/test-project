<?php

namespace App\Modules\Webhooks;

/**
 * Deterministic processing outcomes for synthetic deliveries.
 */
enum DemoScenario: string
{
    case Normal = 'normal';
    case RetryOnce = 'retry_once';
    case NeedsReview = 'needs_review';

    /**
     * Simulate an unavailable dependency on selected attempts.
     */
    public function fails(int $generation, int $attempt): bool
    {
        return $generation === 1 && match ($this) {
            self::Normal => false,
            self::RetryOnce => $attempt === 1,
            self::NeedsReview => true,
        };
    }
}

<?php

namespace App\Modules\Webhooks;

/**
 * Event types exposed by the synthetic webhook adapter.
 */
enum WebhookType: string
{
    case PaymentSucceeded = 'payment.succeeded';
}

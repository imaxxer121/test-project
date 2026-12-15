<?php

namespace App\Modules\Webhooks;

/**
 * Processing state of a logical event.
 */
enum WebhookStatus: string
{
    case Pending = 'pending';
    case Processed = 'processed';
    case Failed = 'failed';
}

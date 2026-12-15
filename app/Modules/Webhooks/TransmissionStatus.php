<?php

namespace App\Modules\Webhooks;

/**
 * HTTP delivery has a lifecycle independent of payment processing.
 */
enum TransmissionStatus: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';
}

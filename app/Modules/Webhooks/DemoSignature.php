<?php

namespace App\Modules\Webhooks;

/**
 * The demo wire signature covers the timestamp and exact HTTP body bytes.
 */
final class DemoSignature
{
    /**
     * Keep outbound and inbound signing contexts independent.
     */
    public static function receiverKey(string $secret): string
    {
        return hash_hmac('sha256', 'demo-receiver', $secret);
    }

    /**
     * Sign a body using the configured synthetic account secret.
     */
    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}

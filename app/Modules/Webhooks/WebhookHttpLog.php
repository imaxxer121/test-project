<?php

namespace App\Modules\Webhooks;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Construct a bounded diagnostic projection without copying headers or raw bodies.
 */
final class WebhookHttpLog
{
    /**
     * Reserve the attempt before I/O so interrupted requests remain visible.
     */
    public static function begin(WebhookEvent $event, string $address, bool $outbound): string
    {
        $id = (string) Str::uuid();
        DB::table('webhook_http_log')->insert([
            'attempt_id' => $id,
            'webhook_event_id' => $event->id,
            'direction' => $outbound ? 'outbound' : 'inbound',
            'method' => 'POST',
            'address' => $address,
            'generation' => $outbound ? $event->delivery_generation : 0,
            'attempt' => $outbound ? $event->delivery_attempt : $event->received_count,
            'request_preview' => json_encode(['id' => $event->external_id, 'type' => $event->type->value], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return $id;
    }

    /**
     * Accept only known receiver outcomes. Ignore untrusted response text.
     */
    public static function finish(string $id, ?int $status, mixed $outcome, int $duration, ?string $error = null): void
    {
        $preview = in_array($outcome, ['accepted', 'duplicate', 'conflict'], true)
            ? json_encode(['outcome' => $outcome], JSON_THROW_ON_ERROR)
            : null;
        DB::table('webhook_http_log')->where('attempt_id', $id)->update([
            'status' => $status,
            'duration_ms' => max(0, $duration),
            'response_preview' => $preview,
            'error_code' => $error,
        ]);
    }
}

<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\DemoSignature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticate the delivery before decoding any business fields.
 */
final class VerifyDemoSignature
{
    /**
     * Verify the configured source account, signature, and timestamp.
     */
    public function handle(Request $request, Closure $next, string $target = 'inbox'): Response
    {
        $accounts = config('webhooks.accounts');
        $secret = $accounts[$request->route('account')] ?? null;
        abort_unless(is_string($secret) && strlen($secret) >= 32, 404);

        if ($target === 'receiver') {
            $secret = DemoSignature::receiverKey($secret);
        }

        $body = $request->getContent();
        abort_if(strlen($body) > 16384, 413);
        abort_unless($request->isJson(), 415);

        $timestamp = (string) $request->header('X-Webhook-Timestamp');
        $signature = (string) $request->header('X-Webhook-Signature');
        abort_unless(
            preg_match('/\A[0-9]{10}\z/', $timestamp) === 1
                && abs(now()->timestamp - (int) $timestamp) <= config('webhooks.signature_window_seconds')
                && hash_equals(DemoSignature::sign($timestamp, $body, $secret), $signature),
            401,
            'Invalid webhook signature.',
        );

        return $next($request);
    }
}

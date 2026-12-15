<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\WebhookType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Local HTTP recipient with a separate durable idempotency boundary.
 */
final class DemoReceiverController
{
    /**
     * Compare the canonical payload on a key collision, including concurrent arrivals.
     */
    public function __invoke(Request $request, string $account): JsonResponse
    {
        $payload = Validator::make($request->json()->all(), [
            'id' => ['required', 'string', 'max:80', 'regex:/\Ademo_[a-z0-9_-]+\z/'],
            'type' => ['required', Rule::enum(WebhookType::class)],
            'amount_cents' => ['required', 'integer:strict', 'min:1', 'max:100000000'],
            'currency' => ['required', 'in:USD,EUR,GBP'],
        ])->validate();
        abort_unless(count($request->json()->all()) === count($payload), 422);
        $key = hash('sha256', 'demo:'.$account.':'.$payload['id']);
        abort_unless(hash_equals($key, (string) $request->header('Idempotency-Key')), 409);
        ksort($payload);
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $inserted = DB::table('webhook_demo_receipts')->insertOrIgnore([
            'operation_key' => $key, 'fingerprint' => $fingerprint, 'created_at' => now(),
        ]);
        if ($inserted === 1) {
            return response()->json(['outcome' => 'accepted'], 201);
        }

        $stored = DB::table('webhook_demo_receipts')->where('operation_key', $key)->value('fingerprint');

        return $stored === $fingerprint
            ? response()->json(['outcome' => 'duplicate'])
            : response()->json(['outcome' => 'conflict'], 409);
    }
}

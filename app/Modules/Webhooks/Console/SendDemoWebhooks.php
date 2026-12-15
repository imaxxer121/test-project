<?php

namespace App\Modules\Webhooks\Console;

use App\Modules\Webhooks\DemoScenario;
use App\Modules\Webhooks\DemoSignature;
use App\Modules\Webhooks\WebhookType;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Replay a reproducible set of synthetic deliveries against the local API.
 */
final class SendDemoWebhooks extends Command
{
    protected $signature = 'webhooks:demo {--run=sample : Stable prefix for the twelve deliveries}';

    protected $description = 'Send twelve synthetic signed deliveries to the local webhook endpoint';

    /**
     * Send eight unique events and four duplicates through the real HTTP boundary.
     */
    public function handle(): int
    {
        $run = $this->option('run');
        $origin = config('webhooks.demo_origin');
        $secret = config('webhooks.accounts.demo-account');
        if (!is_string($secret) || strlen($secret) < 32
            || !is_string($origin) || preg_match('~\Ahttp://(?:nginx|localhost|127\.0\.0\.1)(?::[0-9]{1,5})?\z~', $origin) !== 1
            || preg_match('/\A[a-z0-9_-]{1,32}\z/', $run) !== 1) {
            $this->error('Configure a local demo origin, a secret of at least 32 bytes, and a valid run ID.');

            return self::FAILURE;
        }

        $url = $origin.route('api.v1.webhooks.demo.deliveries.store', ['account' => 'demo-account'], absolute: false);
        $totals = ['accepted' => 0, 'duplicate' => 0];

        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 1, 2, 3, 8] as $number) {
            $body = json_encode([
                'id' => "demo_{$run}_{$number}",
                'type' => WebhookType::PaymentSucceeded->value,
                'payment_reference' => "pay_demo_{$run}_{$number}",
                'amount_cents' => 1200,
                'currency' => 'USD',
                'scenario' => match ($number) {
                    7 => DemoScenario::RetryOnce->value,
                    8 => DemoScenario::NeedsReview->value,
                    default => DemoScenario::Normal->value,
                },
            ], JSON_THROW_ON_ERROR);
            $timestamp = (string) now()->timestamp;

            try {
                $response = Http::withoutRedirecting()->timeout(5)->acceptJson()->withHeaders([
                    'X-Webhook-Timestamp' => $timestamp,
                    'X-Webhook-Signature' => DemoSignature::sign($timestamp, $body, $secret),
                ])->withBody($body, 'application/json')->post($url);
            } catch (ConnectionException) {
                $this->error('The local webhook endpoint could not be reached.');

                return self::FAILURE;
            }

            $outcome = match ($response->status()) {
                202 => 'accepted',
                200 => 'duplicate',
                default => null,
            };
            if ($outcome === null || $response->json('outcome') !== $outcome) {
                $this->error("Delivery $number returned HTTP {$response->status()}.");

                return self::FAILURE;
            }

            $totals[$outcome]++;
        }

        $this->table(['Accepted', 'Duplicate'], [array_values($totals)]);

        return self::SUCCESS;
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\AuthSessions;
use App\Modules\Webhooks\DemoScenario;
use App\Modules\Webhooks\DemoSignature;
use App\Modules\Webhooks\ProcessWebhookJob;
use App\Modules\Webhooks\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Exercise the signed intake, durable queue and authenticated support routes.
 */
final class WebhookMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'test-signing-secret-with-at-least-32-bytes';

    private const string INTAKE = '/api/v1/webhooks/demo/demo-account/deliveries';

    private const string SUPPORT = '/api/v1/webhooks/support/demo-account';

    /**
     * Configure synthetic credentials without using local environment secrets.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'webhooks.accounts' => ['demo-account' => self::SECRET, 'other-account' => self::SECRET],
            'auth.jwt_key' => base64_encode(str_repeat('w', 32)),
            'auth.timebox_duration' => 0,
            'webhooks.delivery_enabled' => false,
        ]);
    }

    public function test_valid_deliveries_are_recorded_once_per_key_and_queued_atomically(): void
    {
        $this->deliver()->assertAccepted()->assertJsonPath('outcome', 'accepted');
        $this->deliver()->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->deliver(amount: 1300)->assertConflict()->assertJsonPath('outcome', 'conflict');
        $this->deliver(account: 'other-account')->assertAccepted();
        $this->assertDatabaseCount('webhook_events', 2);
        $this->assertDatabaseCount('webhook_activity', 4);
        $this->assertDatabaseCount('jobs', 2);
        $this->assertDatabaseCount('webhook_demo_payments', 0);

        $this->work();
        $this->work();
        $this->assertDatabaseCount('webhook_demo_payments', 2);
        $this->assertDatabaseHas('webhook_events', ['account' => 'demo-account', 'status' => 'processed', 'amount_cents' => 1200]);

        $event = WebhookEvent::query()->where('account', 'demo-account')->firstOrFail();
        ProcessWebhookJob::enqueue($event->id, $event->generation);
        $this->work();
        $this->assertDatabaseCount('webhook_demo_payments', 2);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_signature_covers_raw_bytes_and_rejects_stale_or_malformed_deliveries(): void
    {
        $body = $this->body();
        $this->postRaw($body."\n", signedBody: $body)->assertUnauthorized();
        $this->postRaw($body, timestamp: (string) (now()->timestamp - 301))->assertUnauthorized();
        $this->postRaw('{')->assertBadRequest();
        $this->postRaw('{"id":"demo_case"}')->assertUnprocessable();
        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_queue_insert_failure_rolls_back_the_whole_acceptance(): void
    {
        config(['queue.connections.webhooks.table' => 'missing_webhook_jobs']);

        $this->deliver()->assertServiceUnavailable()->assertHeader('Retry-After', '5');
        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertDatabaseCount('webhook_activity', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_worker_recovers_transient_failure_and_retains_attempt_history(): void
    {
        $this->deliver(scenario: DemoScenario::RetryOnce)->assertAccepted();
        $this->work();
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'processing', 'attempt' => 1, 'outcome' => 'retry_scheduled']);
        $this->assertDatabaseCount('webhook_demo_payments', 0);
        $this->assertDatabaseCount('jobs', 1);

        $this->travel(5)->seconds();
        $this->work();
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'processing', 'attempt' => 2, 'outcome' => 'processed']);
        $this->assertDatabaseHas('webhook_events', ['external_id' => 'demo_case', 'status' => 'processed', 'last_error' => null]);
        $this->assertDatabaseCount('webhook_demo_payments', 1);
    }

    public function test_a_new_worker_can_process_an_abandoned_reservation(): void
    {
        $this->deliver()->assertAccepted();
        $this->assertNotNull(Queue::connection('webhooks')->pop());
        $this->assertDatabaseCount('webhook_demo_payments', 0);

        $this->travel(46)->seconds();
        $this->work();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('webhook_demo_payments', 1);
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'processing', 'attempt' => 2, 'outcome' => 'processed']);
    }

    public function test_only_permitted_support_can_retry_a_failed_event_and_the_action_is_audited(): void
    {
        $this->deliver(scenario: DemoScenario::NeedsReview)->assertAccepted();
        $eventId = WebhookEvent::query()->value('id');
        $retry = self::SUPPORT."/events/{$eventId}/retry";
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->work();
            $this->travel(5)->seconds();
        }
        $this->assertDatabaseHas('webhook_events', ['id' => $eventId, 'status' => 'failed']);

        $viewer = $this->supportUser('demo-account');
        $operator = $this->supportUser('demo-account', retry: true);
        $other = $this->supportUser('other-account', retry: true);
        $this->postJson($retry, [], $this->headers($viewer))->assertForbidden();
        $this->postJson($retry, [], $this->headers($other))->assertForbidden();
        $this->postJson($retry, [], $this->headers($operator))->assertAccepted();
        $this->postJson($retry, [], $this->headers($operator))->assertConflict();
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'manual_retry', 'actor_id' => $operator->id, 'generation' => 2]);

        ProcessWebhookJob::enqueue($eventId, 1);
        $this->work();
        $this->work();
        $this->postJson($retry, [], $this->headers($operator))->assertConflict();
        $this->assertDatabaseCount('webhook_demo_payments', 1);
        $this->assertDatabaseHas('webhook_events', ['status' => 'processed', 'generation' => 2]);
    }

    public function test_monitoring_endpoints_scope_search_counts_and_activity_to_the_account(): void
    {
        $this->deliver()->assertAccepted();
        $this->deliver(account: 'other-account')->assertAccepted();
        $this->deliver(account: 'other-account', event: 'demo_private')->assertAccepted();
        $viewer = $this->supportUser('demo-account');
        $headers = $this->headers($viewer);
        $eventId = WebhookEvent::query()->where('account', 'demo-account')->value('id');
        $otherId = WebhookEvent::query()->where('account', 'other-account')->value('id');

        $this->getJson(self::SUPPORT.'/summary')->assertUnauthorized();
        $this->getJson('/api/v1/webhooks/support/other-account/summary', $headers)->assertForbidden();
        $this->getJson(self::SUPPORT.'/summary', $headers)->assertOk()->assertJsonPath('counts.pending', 1)->assertJsonPath('can_retry', false);
        $this->getJson(self::SUPPORT.'/events?event_id=demo_case&status=pending', $headers)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $eventId)->assertJsonMissingPath('data.0.fingerprint');
        $this->getJson(self::SUPPORT.'/events?event_id=demo_private', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::SUPPORT.'/events?status=unknown', $headers)->assertUnprocessable();
        $this->getJson(self::SUPPORT."/events/{$eventId}", $headers)->assertOk()->assertJsonPath('activity.data.0.outcome', 'accepted');
        $this->getJson(self::SUPPORT."/events/{$otherId}", $headers)->assertNotFound();
        $this->withoutVite();
        $this->get('/api/v1/webhooks/monitor')->assertOk()
            ->assertSee('Webhook monitor · Test Company')
            ->assertSee('id="monitor-routes"', false)
            ->assertDontSee('demo_private');
    }

    /**
     * Run one actual database-queued job.
     */
    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'webhooks', '--once' => true, '--sleep' => 0])
            ->assertSuccessful();
    }

    /**
     * Create a support account membership for a synthetic user.
     */
    private function supportUser(string $account, bool $retry = false): User
    {
        $user = User::factory()->create();
        DB::table('webhook_support_access')->insert(['user_id' => $user->id, 'account' => $account, 'can_retry' => $retry]);

        return $user;
    }

    /**
     * Get a real API token using the existing auth module.
     *
     * @return array{Authorization: string}
     */
    private function headers(User $user): array
    {
        $token = app(AuthSessions::class)->create($user)['access_token'];
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * Send a signed synthetic payment.
     */
    private function deliver(
        string $account = 'demo-account',
        int $amount = 1200,
        DemoScenario $scenario = DemoScenario::Normal,
        string $event = 'demo_case',
    ): TestResponse {
        return $this->postRaw($this->body($amount, $scenario, $event), account: $account);
    }

    /**
     * Encode the synthetic wire payload.
     */
    private function body(int $amount = 1200, DemoScenario $scenario = DemoScenario::Normal, string $event = 'demo_case'): string
    {
        return json_encode([
            'id' => $event, 'type' => 'payment.succeeded', 'payment_reference' => 'pay_demo_case',
            'amount_cents' => $amount, 'currency' => 'USD', 'scenario' => $scenario->value,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Send exact bytes, optionally signing a mismatched body.
     */
    private function postRaw(string $body, ?string $signedBody = null, ?string $timestamp = null, string $account = 'demo-account'): TestResponse
    {
        $timestamp ??= (string) now()->timestamp;

        return $this->call('POST', str_replace('demo-account', $account, self::INTAKE), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_X_WEBHOOK_SIGNATURE' => DemoSignature::sign($timestamp, $signedBody ?? $body, self::SECRET),
        ], content: $body);
    }
}

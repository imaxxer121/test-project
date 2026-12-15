<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\AuthSessions;
use App\Modules\Webhooks\DemoSignature;
use App\Modules\Webhooks\WebhookEvent;
use App\Modules\Webhooks\WebhookInbox;
use App\Modules\Webhooks\WebhookTransmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Exercise the database queue, HTTP boundary, account permissions and archival.
 */
final class WebhookDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'only-for-synthetic-receiver-in-tests';

    private const string BASE = '/api/v1/webhooks/support/demo-account';

    private const string RECEIVER = '/api/v1/webhooks/demo/demo-account/receiver';

    /**
     * Allow only explicitly faked HTTP calls.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'webhooks.accounts' => ['demo-account' => self::SECRET],
            'webhooks.delivery_enabled' => true,
            'webhooks.demo_origin' => 'http://nginx',
            'auth.jwt_key' => base64_encode(str_repeat('y', 32)),
        ]);
        Http::preventStrayRequests();
    }

    /**
     * A new HTTP generation keeps the operation key and creates a fresh attempt ID.
     */
    public function test_redelivery_is_fenced_and_leaves_the_payment_untouched(): void
    {
        Http::fakeSequence()->push(['outcome' => 'accepted', 'email' => 'private@example.test'], 201)
            ->push(['outcome' => 'duplicate']);
        $url = $this->accept();
        $headers = $this->operator();
        $this->postJson($url.'/redeliver', ['generation' => 0], $headers)->assertConflict();
        $this->work();
        $this->postJson($url.'/archive', [], $headers)->assertConflict();
        $this->work();
        $this->postJson($url.'/redeliver', [], $headers)->assertUnprocessable();
        $this->postJson($url.'/redeliver', ['generation' => 1], $headers)->assertAccepted();
        $this->postJson($url.'/redeliver', ['generation' => 1], $headers)->assertConflict();
        $this->work();
        $this->postJson($url.'/redeliver', ['generation' => 1], $headers)->assertConflict();
        $this->postJson($url.'/retry', [], $headers)->assertConflict();
        $this->assertDatabaseCount('webhook_demo_payments', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('webhook_http_log', 3);
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'redelivery', 'outcome' => 'queued']);
        $log = $this->getJson($url, $headers)->assertOk()->assertJsonPath('data.delivery_status', 'delivered')
            ->assertJsonPath('http.data.0.status', 200)->assertJsonPath('http.data.1.status', 201)
            ->assertJsonPath('http.data.2.direction', 'inbound')->assertJsonPath('http.data.2.status', 202);
        $log->assertDontSee('private@example.test')->assertDontSee('pay_demo_case')->assertDontSee('signature');
        $calls = Http::recorded();
        $this->assertCount(2, $calls);
        $this->assertSame($calls[0][0]->header('Idempotency-Key'), $calls[1][0]->header('Idempotency-Key'));
        $this->assertNotSame($calls[0][0]->header('X-Attempt-Id'), $calls[1][0]->header('X-Attempt-Id'));
        $this->assertSame($calls[1][0]->header('X-Attempt-Id')[0], $log->json('http.data.0.attempt_id'));
    }

    /**
     * Replayed intake does not undo an archive, change the ledger or dispatch new jobs.
     */
    public function test_archived_records_keep_history_and_can_be_restored_only_by_authorized_users(): void
    {
        Http::fake(['*' => Http::response(['outcome' => 'accepted'], 201)]);
        $url = $this->accept();
        $headers = $this->operator();
        $this->postJson($url.'/archive', [], $headers)->assertConflict();
        $this->work();
        $this->work();
        $this->postJson($url.'/archive', [], $headers)->assertOk();
        $this->postJson($url.'/archive', [], $headers)->assertConflict();
        $this->postJson($url.'/redeliver', ['generation' => 1], $headers)->assertConflict();
        $this->accept();
        $this->getJson(self::BASE.'/summary', $headers)->assertJsonPath('counts.processed', 0)->assertJsonPath('archived', 1);
        $this->getJson(self::BASE.'/events', $headers)->assertJsonCount(0, 'data');
        $this->getJson(self::BASE.'/events?archived=1', $headers)->assertJsonCount(1, 'data');
        $this->getJson($url, $headers)->assertJsonPath('http.data.0.status', 200)->assertJsonCount(3, 'http.data');
        $this->postJson($url.'/restore', [], $headers)->assertOk();
        $this->postJson($url.'/restore', [], $headers)->assertConflict();
        $this->getJson(self::BASE.'/summary', $headers)->assertJsonPath('counts.processed', 1);
        $this->assertDatabaseCount('webhook_demo_payments', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'archive', 'outcome' => 'archived']);
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'archive', 'outcome' => 'restored']);
        Http::assertSentCount(1);

        foreach ([$this->operator(false), $this->operator(true, 'other-account')] as $viewer) {
            $this->app['auth']->forgetGuards();
            foreach (['archive', 'restore', 'redeliver'] as $action) {
                $this->postJson($url.'/'.$action, ['generation' => 1], $viewer)->assertForbidden();
            }
        }
    }

    /**
     * A connection error, a rate limit and a server error exhaust the retry budget.
     */
    public function test_transient_faults_back_off_and_manual_redelivery_recovers(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            return match (++$calls) {
                1 => throw new ConnectionException('sensitive detail'),
                2 => Http::response(['outcome' => 'untrusted'], 429),
                3 => Http::response('private response', 503),
                default => Http::response(['outcome' => 'duplicate']),
            };
        });
        $url = $this->accept();
        $this->work();
        $this->work();
        $this->assertDatabaseHas('webhook_http_log', ['error_code' => 'connection_or_timeout']);
        $this->assertGreaterThan(now()->timestamp, DB::table('jobs')->value('available_at'));
        $this->travel(3)->seconds();
        $this->work();
        $this->travel(7)->seconds();
        $this->work();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('webhook_events', ['status' => 'processed', 'delivery_status' => 'failed']);
        $headers = $this->operator();
        $this->getJson($url, $headers)->assertDontSee('private response')->assertDontSee('untrusted')
            ->assertDontSee('sensitive detail')->assertJsonPath('http.data.0.attempt', 3);
        $this->postJson($url.'/redeliver', ['generation' => 1], $headers)->assertAccepted();
        $this->work();
        $this->assertDatabaseHas('webhook_events', ['delivery_status' => 'delivered']);
        $this->assertDatabaseCount('webhook_demo_payments', 1);
        $this->assertSame(4, $calls);
    }

    /**
     * A conflict is permanent. Late workers cannot send a settled generation again.
     */
    public function test_permanent_failure_does_not_retry_or_follow_an_external_origin(): void
    {
        Http::fake(['*' => Http::response(['outcome' => 'conflict'], 409)]);
        $url = $this->accept();
        $this->work();
        $this->work();
        $this->assertDatabaseHas('webhook_events', ['delivery_status' => 'failed']);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertFalse(app(WebhookTransmission::class)->send(WebhookEvent::query()->firstOrFail()->id, 1, 2, 3));
        config(['webhooks.demo_origin' => 'https://example.invalid']);
        $this->postJson($url.'/redeliver', ['generation' => 1], $this->operator())->assertConflict();
        Http::assertSentCount(1);
    }

    /**
     * The local receiver checks signed content and a unique logical key.
     */
    public function test_receiver_accepts_duplicates_and_rejects_changed_data(): void
    {
        $this->receive(1200, false)->assertUnauthorized();
        $this->receive(1200)->assertCreated()->assertJsonPath('outcome', 'accepted');
        $this->receive(1200)->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->receive(1300)->assertConflict()->assertJsonPath('outcome', 'conflict');
        $this->assertDatabaseCount('webhook_demo_receipts', 1);
    }

    /**
     * Submit the exact bytes signed for this recipient.
     */
    private function receive(int $amount, bool $valid = true): TestResponse
    {
        $body = json_encode(['id' => 'demo_case', 'type' => 'payment.succeeded', 'amount_cents' => $amount, 'currency' => 'USD'], JSON_THROW_ON_ERROR);
        $time = (string) now()->timestamp;

        return $this->call('POST', self::RECEIVER, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => hash('sha256', 'demo:demo-account:demo_case'),
            'HTTP_X_WEBHOOK_TIMESTAMP' => $time,
            'HTTP_X_WEBHOOK_SIGNATURE' => DemoSignature::sign($time, $body, $valid ? DemoSignature::receiverKey(self::SECRET) : self::SECRET),
        ], content: $body);
    }

    /**
     * Enqueue a normal synthetic payment through the inbox.
     */
    private function accept(): string
    {
        app(WebhookInbox::class)->accept('demo-account', [
            'id' => 'demo_case', 'type' => 'payment.succeeded', 'amount_cents' => 1200, 'currency' => 'USD',
            'payment_reference' => 'pay_demo_case', 'scenario' => 'normal',
        ]);

        return self::BASE.'/events/'.WebhookEvent::query()->firstOrFail()->id;
    }

    /**
     * Issue a genuine session with explicit per-account permissions.
     *
     * @return array{Authorization: string}
     */
    private function operator(bool $manage = true, string $account = 'demo-account'): array
    {
        $user = User::factory()->create();
        DB::table('webhook_support_access')->insert([
            'user_id' => $user->id, 'account' => $account, 'can_retry' => true,
            'can_redeliver' => $manage, 'can_archive' => $manage,
        ]);
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.app(AuthSessions::class)->create($user)['access_token']];
    }

    /**
     * Consume one database queue entry.
     */
    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'webhooks', '--once' => true, '--sleep' => 0])->assertSuccessful();
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\AuthSessions;
use App\Modules\Webhooks\ProcessWebhookJob;
use App\Modules\Webhooks\WebhookInbox;
use App\Modules\Webhooks\WebhookProcessing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Exercise manual actions through the authorized support API.
 */
final class ManageWebhookEventsTest extends TestCase
{
    use RefreshDatabase;

    private const string EVENTS = '/api/v1/webhooks/support/demo-account/events';

    private const array PAYMENT = ['event_id' => 'demo_editor', 'amount_cents' => 4500, 'currency' => 'EUR'];

    /**
     * Keep all notifications local and inspect the jobs without running a daemon.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'auth.jwt_key' => base64_encode(random_bytes(32)),
            'webhooks.delivery_enabled' => true,
            'webhooks.demo_origin' => 'http://127.0.0.1:8096',
            'webhooks.accounts' => ['demo-account' => str_repeat('s', 32)],
        ]);
    }

    /**
     * Authenticate the operator with independently selectable permissions.
     */
    private function signIn(bool $manage = true, bool $retry = true): int
    {
        $user = User::factory()->create();
        DB::table('webhook_support_access')->insert([
            'user_id' => $user->id, 'account' => 'demo-account', 'can_manage' => $manage,
            'can_retry' => $retry, 'can_archive' => true,
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken(app(AuthSessions::class)->create($user)['access_token']);

        return $user->id;
    }

    /**
     * Share upstream IDs without inventing any HTTP deliveries for manual creation.
     */
    public function test_creation_deduplicates_even_after_archiving(): void
    {
        $actor = $this->signIn();
        $data = self::PAYMENT + ['status' => 'failed'];
        $id = $this->postJson(self::EVENTS, $data)->assertCreated()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.generation', 1)->json('data.id');
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'manual_create', 'outcome' => 'failed', 'actor_id' => $actor]);
        $this->assertDatabaseCount('webhook_http_log', 0);
        $this->postJson(self::EVENTS, $data)->assertConflict();
        $this->postJson(self::EVENTS.'/'.$id.'/archive')->assertOk();
        $this->postJson(self::EVENTS, ['amount_cents' => 75] + $data)->assertConflict();
        $this->patchJson(self::EVENTS.'/'.$id.'/status', [
            'status' => 'processed', 'expected_status' => 'failed', 'generation' => 1,
        ])->assertConflict();
        $outcome = app(WebhookInbox::class)->accept('demo-account', [
            'id' => 'demo_editor', 'type' => 'payment.succeeded', 'amount_cents' => 4500, 'currency' => 'EUR',
            'payment_reference' => 'pay_demo_editor', 'scenario' => 'normal',
        ]);
        $this->assertSame('duplicate', $outcome->value);
        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('webhook_demo_payments', 0);
    }

    /**
     * The worker cannot execute an older job after an operator intervenes.
     */
    public function test_status_changes_fence_stale_jobs_and_share_one_ledger_entry(): void
    {
        $actor = $this->signIn();
        $id = $this->postJson(self::EVENTS, self::PAYMENT)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->json('data.id');
        $url = self::EVENTS.'/'.$id.'/status';
        $fail = ['status' => 'failed', 'expected_status' => 'pending', 'generation' => 1];
        $this->patchJson($url, $fail)->assertOk()->assertJsonPath('data.status', 'failed');
        $this->patchJson($url, $fail)->assertConflict();
        $this->patchJson($url, ['status' => 'pending', 'expected_status' => 'failed', 'generation' => 1])
            ->assertOk()->assertJsonPath('data.generation', 2);
        $this->patchJson($url, $fail)->assertConflict();
        $this->assertDatabaseCount('jobs', 2);
        $this->assertFalse(app(WebhookProcessing::class)->process($id, 1, 1, 3));
        $this->assertDatabaseCount('webhook_demo_payments', 0);
        $this->patchJson($url, ['status' => 'processed', 'expected_status' => 'pending', 'generation' => 2])
            ->assertOk()->assertJsonPath('data.status', 'processed')->assertJsonPath('data.delivery_status', 'pending');
        $this->assertDatabaseHas('webhook_activity', ['kind' => 'manual_status', 'outcome' => 'pending_to_processed', 'actor_id' => $actor]);
        $this->patchJson($url, ['status' => 'failed', 'expected_status' => 'processed', 'generation' => 2])->assertConflict();
        $this->assertFalse(app(WebhookProcessing::class)->process($id, 2, 1, 3));
        $this->assertDatabaseCount('webhook_demo_payments', 1);
        $this->assertDatabaseCount('jobs', 3);
    }

    /**
     * A processed event always corresponds to a genuine local ledger row.
     */
    public function test_creating_a_processed_event_dispatches_only_the_notification(): void
    {
        Queue::fake();
        $this->signIn();
        $this->postJson(self::EVENTS, self::PAYMENT + ['status' => 'processed'])->assertCreated()
            ->assertJsonPath('data.status', 'processed');
        $this->assertDatabaseHas('webhook_demo_payments', ['amount_cents' => 4500, 'currency' => 'EUR']);
        Queue::assertNotPushed(ProcessWebhookJob::class);
        Queue::assertCount(1);
    }

    /**
     * Respect account scope, separate grants, and strict integer amounts.
     */
    public function test_validation_and_access(): void
    {
        $this->postJson(self::EVENTS, self::PAYMENT)->assertUnauthorized();
        $this->signIn(manage: false);
        $this->postJson(self::EVENTS, self::PAYMENT)->assertForbidden();
        $this->patchJson(self::EVENTS.'/1/status')->assertForbidden();
        $this->signIn(retry: false);
        $this->postJson(str_replace('demo-account', 'other-account', self::EVENTS), self::PAYMENT)->assertForbidden();
        $this->postJson(self::EVENTS, ['amount_cents' => '25', 'currency' => 'XXX', 'status' => 'sent', 'event_id' => 'bad'])
            ->assertUnprocessable()->assertJsonValidationErrors(['amount_cents', 'currency', 'status', 'event_id']);
        $id = $this->postJson(self::EVENTS, self::PAYMENT + ['status' => 'failed'])->assertCreated()->json('data.id');
        $this->patchJson(self::EVENTS.'/'.$id.'/status', ['status' => 'pending'])->assertUnprocessable();
        $this->patchJson(self::EVENTS.'/'.$id.'/status', ['status' => 'processed', 'expected_status' => 'failed', 'generation' => 1])
            ->assertForbidden();
        $this->assertDatabaseCount('webhook_demo_payments', 0);
    }
}

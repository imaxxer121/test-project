<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\AuthChannel;
use App\Modules\Auth\AuthIdentity;
use App\Modules\Auth\AuthSessions;
use App\Modules\Auth\LoginChallenge;
use App\Modules\Telegram\TelegramBot;
use App\Modules\Telegram\TelegramUpdateReceived;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class TelegramAuthTest extends TestCase
{
    use RefreshDatabase;

    private const AUTH = '/api/v1/auth';

    private const BOT_API = 'https://telegram-api.example.test/gateway';

    private const BOT = self::BOT_API.'/bot123456:test_token';

    private const BOT_LINK = 'https://telegram-links.example.test/bots';

    private const TELEGRAM_ID = 100200300;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'auth.jwt_key' => base64_encode(str_repeat('a', 32)),
            'services.telegram.username' => 'fleetsoft_test_bot',
            'services.telegram.token' => '123456:test_token',
            'services.telegram.api_url' => self::BOT_API.'/',
            'services.telegram.link_url' => self::BOT_LINK.'/',
        ]);

        Http::preventStrayRequests();
    }

    public function test_login_rotates_refresh_and_logout_revokes_the_session(): void
    {
        $user = $this->linkedUser();
        $challenge = $this->startChallenge();
        $code = $this->deliverCode($challenge['challenge_id']);

        $this->verifyChallenge($challenge, $code, str_repeat('0', 64))->assertUnprocessable();

        $tokens = $this->verifyChallenge($challenge, $code)
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900)
            ->json();

        $this->verifyChallenge($challenge, $code)->assertUnprocessable();
        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertDatabaseMissing('auth_challenges', ['verifier_hash' => $challenge['verifier']]);
        $this->assertDatabaseMissing('auth_sessions', ['refresh_token_hash' => explode('.', $tokens['refresh_token'])[1]]);

        $this->getJson(self::AUTH.'/me', ['Authorization' => 'Bearer '.$tokens['access_token']])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]]);

        $refreshed = $this->postJson(self::AUTH.'/refresh', ['refresh_token' => $tokens['refresh_token']])
            ->assertOk()
            ->json();

        $this->assertNotSame($tokens['refresh_token'], $refreshed['refresh_token']);
        $this->assertNotSame($tokens['access_token'], $refreshed['access_token']);
        $this->postJson(self::AUTH.'/refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->postJson(self::AUTH.'/logout', [], ['Authorization' => 'Bearer '.$refreshed['access_token']])
            ->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->getJson(self::AUTH.'/me', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertUnauthorized();
        $this->postJson(self::AUTH.'/refresh', ['refresh_token' => $refreshed['refresh_token']])->assertUnauthorized();
    }

    /**
     * A discarded login cannot issue tokens, even with the correct code.
     */
    public function test_cancellation_requires_the_original_verifier_and_allows_a_new_challenge(): void
    {
        $this->linkedUser();
        $challenge = $this->startChallenge();
        $code = $this->deliverCode($challenge['challenge_id']);
        $cancel = self::AUTH.'/challenges/'.$challenge['challenge_id'].'/cancel';
        $this->postJson($cancel, [])->assertUnprocessable();
        $this->postJson($cancel, ['verifier' => str_repeat('0', 64)])->assertNoContent();
        $this->assertDatabaseHas('auth_challenges', ['id' => $challenge['challenge_id'], 'consumed_at' => null]);
        $this->postJson($cancel, ['verifier' => $challenge['verifier']])->assertNoContent();
        $this->verifyChallenge($challenge, $code)->assertUnprocessable();
        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertNotSame($challenge['challenge_id'], $this->startChallenge()['challenge_id']);
    }

    public function test_five_wrong_codes_close_the_challenge(): void
    {
        $this->linkedUser();
        $challenge = $this->startChallenge();
        $code = $this->deliverCode($challenge['challenge_id']);
        $wrongCode = $code === '000000' ? '000001' : '000000';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->verifyChallenge($challenge, $wrongCode)->assertUnprocessable();
        }

        $this->verifyChallenge($challenge, $code)->assertUnprocessable();
        $this->assertDatabaseHas('auth_challenges', ['id' => $challenge['challenge_id'], 'attempts' => 5]);
        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_expired_codes_cannot_start_a_session(): void
    {
        $this->linkedUser();
        $challenge = $this->startChallenge();
        $code = $this->deliverCode($challenge['challenge_id']);

        $this->travel(301)->seconds();

        $this->verifyChallenge($challenge, $code)->assertUnprocessable();
        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_bot_delivers_codes_only_to_linked_users_in_private_chats(): void
    {
        $this->linkedUser();
        $challenge = $this->startChallenge();
        $unlinked = $this->telegramUpdate($challenge['challenge_id'], 100200301);
        $group = $this->telegramUpdate($challenge['challenge_id']);
        $group['update_id'] = 2;
        $group['message']['chat']['type'] = 'group';

        Http::fake([
            self::BOT.'/getUpdates' => Http::sequence()
                ->push(['ok' => true, 'result' => [$unlinked]])
                ->push(['ok' => true, 'result' => [$group]]),
        ]);

        $this->listenOnce()->assertExitCode(0);
        $this->listenOnce()->assertExitCode(0);

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
        $this->assertDatabaseHas('auth_challenges', ['id' => $challenge['challenge_id'], 'code_hash' => null, 'user_id' => null]);
    }

    public function test_a_failed_delivery_can_retry_the_same_telegram_update(): void
    {
        $user = $this->linkedUser();
        $challenge = $this->startChallenge();
        $update = $this->telegramUpdate($challenge['challenge_id']);

        Http::fake([
            self::BOT.'/getUpdates' => Http::sequence()
                ->push(['ok' => true, 'result' => [$update]])
                ->push(['ok' => true, 'result' => [$update]])
                ->push(['ok' => true, 'result' => [$update]]),
            self::BOT.'/sendMessage' => Http::sequence()
                ->push(['ok' => false], 500)
                ->push(['ok' => true, 'result' => []]),
        ]);

        $this->listenOnce()->assertExitCode(1);
        $this->assertDatabaseHas('auth_challenges', ['id' => $challenge['challenge_id'], 'code_hash' => null, 'user_id' => $user->id]);

        $this->listenOnce()->assertExitCode(0);
        $this->listenOnce()->assertExitCode(0);
        $messages = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
        $this->assertCount(2, $messages);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $messages->last()[0]['text'], $matches));

        $this->verifyChallenge($challenge, $matches[1])->assertOk();
    }

    public function test_operator_can_create_a_passwordless_user_but_cannot_reassign_a_telegram_id(): void
    {
        $arguments = ['email' => 'driver@example.test', 'telegram-id' => (string) self::TELEGRAM_ID, '--name' => 'Driver'];

        $this->artisan('auth:telegram:link', $arguments)->assertExitCode(0);
        $this->artisan('auth:telegram:link', $arguments)->assertExitCode(0);
        $this->artisan('auth:telegram:link', [...$arguments, 'email' => 'other@example.test'])->assertExitCode(1);

        $this->assertDatabaseHas('users', ['email' => 'driver@example.test', 'password' => null]);
        $this->assertDatabaseMissing('users', ['email' => 'other@example.test']);
        $this->assertDatabaseCount('auth_identities', 1);
    }

    public function test_start_is_unavailable_until_the_bot_is_configured(): void
    {
        config(['services.telegram.token' => null]);

        $this->postJson(self::AUTH.'/challenges')->assertStatus(503);
        $this->assertDatabaseCount('auth_challenges', 0);
        Http::assertNothingSent();
    }

    public function test_shared_listener_publishes_updates_outside_the_login_flow(): void
    {
        $update = ['update_id' => 3, 'callback_query' => ['id' => 'other-feature']];
        $received = [];
        Event::listen(TelegramUpdateReceived::class, function (TelegramUpdateReceived $event) use (&$received): void {
            $received[] = $event->update;
        });

        Http::fake([self::BOT.'/getUpdates' => Http::response(['ok' => true, 'result' => [$update]])]);

        $this->artisan('telegram:listen', ['--once' => true, '--no-interaction' => true])->assertExitCode(0);

        $this->assertSame([$update], $received);
        Http::assertSentCount(1);
    }

    public function test_shared_client_sends_a_regular_message_with_transport_configuration(): void
    {
        config(['services.telegram.username' => null, 'services.telegram.link_url' => null]);
        Http::fake([self::BOT.'/sendMessage' => Http::response(['ok' => true, 'result' => []])]);

        app(TelegramBot::class)->sendMessage('123456789', 'FleetSoft notification');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BOT.'/sendMessage'
            && $request['chat_id'] === '123456789'
            && $request['text'] === 'FleetSoft notification');
    }

    public function test_api_rejects_expired_access_tokens_and_tokens_for_a_different_audience(): void
    {
        $tokens = app(AuthSessions::class)->create(User::factory()->create());
        $key = base64_decode(config('auth.jwt_key'));
        $claims = (array) JWT::decode($tokens['access_token'], new Key($key, 'HS256'));

        foreach ([['exp' => time() - 1], ['aud' => 'another-api']] as $invalidClaims) {
            $token = JWT::encode([...$claims, ...$invalidClaims], $key, 'HS256');

            $this->getJson(self::AUTH.'/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        }
    }

    public function test_protected_route_returns_json_to_an_unauthenticated_browser(): void
    {
        $this->get(self::AUTH.'/me', ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    private function linkedUser(): User
    {
        $user = User::factory()->create();
        AuthIdentity::query()->create([
            'user_id' => $user->id,
            'channel' => AuthChannel::Telegram,
            'external_id' => (string) self::TELEGRAM_ID,
        ]);

        return $user;
    }

    private function startChallenge(): array
    {
        $challenge = $this->postJson(self::AUTH.'/challenges')->assertCreated()
            ->assertJsonPath('expires_in', 300)->json();

        $this->assertSame(self::BOT_LINK.'/fleetsoft_test_bot?start='.$challenge['challenge_id'], $challenge['telegram_url']);
        $this->assertSame(AuthChannel::Telegram, LoginChallenge::query()->findOrFail($challenge['challenge_id'])->channel);

        return $challenge;
    }

    private function telegramUpdate(string $challengeId, int $sender = self::TELEGRAM_ID): array
    {
        return [
            'update_id' => 1,
            'message' => [
                'from' => ['id' => $sender, 'is_bot' => false],
                'chat' => ['id' => $sender, 'type' => 'private'],
                'text' => '/start '.$challengeId,
            ],
        ];
    }

    private function deliverCode(string $challengeId): string
    {
        Http::fake([
            self::BOT.'/getUpdates' => Http::response(['ok' => true, 'result' => [$this->telegramUpdate($challengeId)]]),
            self::BOT.'/sendMessage' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->listenOnce()->assertExitCode(0);

        $messages = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
        $this->assertCount(1, $messages);
        $this->assertSame((string) self::TELEGRAM_ID, $messages->first()[0]['chat_id']);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $messages->first()[0]['text'], $matches));

        return $matches[1];
    }

    private function verifyChallenge(array $challenge, string $code, ?string $verifier = null): TestResponse
    {
        return $this->postJson(self::AUTH.'/challenges/'.$challenge['challenge_id'].'/verify', [
            'code' => $code,
            'verifier' => $verifier ?? $challenge['verifier'],
        ]);
    }

    private function listenOnce(): PendingCommand
    {
        return $this->artisan('auth:telegram:listen', ['--once' => true, '--no-interaction' => true]);
    }
}

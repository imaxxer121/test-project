<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class PasswordAuthTest extends TestCase
{
    use RefreshDatabase;

    private const AUTH = '/api/v1/auth';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'auth.jwt_key' => base64_encode(str_repeat('p', 32)),
            'auth.timebox_duration' => 0,
            'services.telegram.token' => null,
        ]);
    }

    public function test_password_login_uses_the_api_session_when_telegram_is_unconfigured(): void
    {
        $password = '  a local пароль:with "quotes"  ';
        $user = User::factory()->create(['password' => $password]);

        $tokens = $this->login($user->email, $password)
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token', 'refresh_token', 'refresh_expires_at'])
            ->json();

        $this->getJson(self::AUTH.'/me', ['Authorization' => 'Bearer '.$tokens['access_token']])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertDatabaseHas('auth_sessions', ['user_id' => $user->id]);
    }

    public function test_invalid_password_unknown_email_and_passwordless_accounts_receive_the_same_error(): void
    {
        $user = User::factory()->create();
        $passwordless = User::factory()->create(['password' => null]);

        foreach ([$user->email, $passwordless->email, 'unknown@example.test'] as $email) {
            $this->login($email, 'incorrect password')
                ->assertUnauthorized()
                ->assertJsonPath('message', 'The email or password is invalid.');
        }

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_password_attempts_are_limited_per_email_across_casing(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login('local@example.test', 'incorrect password')->assertUnauthorized();
        }

        $this->postJson(self::AUTH.'/password/login', ['email' => 'LOCAL@example.test', 'password' => 'incorrect password'])
            ->assertTooManyRequests();
    }

    public function test_existing_json_login_is_available_when_authorization_is_absent(): void
    {
        $password = 'a local password';
        $user = User::factory()->create(['password' => $password]);

        $this->postJson(self::AUTH.'/password/login', ['email' => $user->email, 'password' => $password])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer');
    }

    public function test_password_login_accepts_basic_authorization(): void
    {
        $password = 'a local password:with punctuation!';
        $user = User::factory()->create(['password' => $password]);

        $this->postJson(self::AUTH.'/password/login', [], [
            'Authorization' => 'Basic '.base64_encode($user->email.':'.$password),
        ])->assertOk()->assertJsonPath('token_type', 'Bearer');
    }

    public function test_invalid_authorization_does_not_fall_back_to_body_credentials(): void
    {
        $password = 'a local password';
        $user = User::factory()->create(['password' => $password]);

        foreach (['Base !!!', 'Basic '.base64_encode($user->email), 'Bearer token'] as $header) {
            $this->postJson(self::AUTH.'/password/login', ['email' => $user->email, 'password' => $password], ['Authorization' => $header])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['email', 'password']);
        }

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_operator_can_set_a_password_and_changing_it_revokes_existing_tokens(): void
    {
        $email = 'local@example.test';
        $previous = 'a strong local password';
        $next = '  next password with "spaces"  ';

        $this->artisan('auth:password:set', ['email' => $email, '--name' => 'Local User'])
            ->expectsQuestion('Password', $previous)
            ->expectsQuestion('Confirm password', $previous)
            ->assertExitCode(0);

        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertNotSame($previous, $user->getAuthPassword());
        $tokens = $this->login($email, $previous)->assertOk()->json();

        $this->artisan('auth:password:set', ['email' => $email])
            ->expectsQuestion('Password', $next)
            ->expectsQuestion('Confirm password', $next)
            ->assertExitCode(0);

        $this->getJson(self::AUTH.'/me', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertUnauthorized();
        $this->postJson(self::AUTH.'/refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
        $this->login($email, $previous)->assertUnauthorized();
        $this->login($email, $next)->assertOk();
    }

    private function login(string $email, string $password): TestResponse
    {
        return $this->postJson(self::AUTH.'/password/login', [], [
            'Authorization' => 'Base '.base64_encode($email.':'.$password),
        ]);
    }
}

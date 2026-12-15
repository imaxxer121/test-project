<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exercise the browser transport independently of the public token-pair contract.
 */
final class MonitorSessionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Give the encrypted browser session a fresh key in a clean checkout.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    /**
     * Restore across separate requests, rotate the secret, then invalidate both sessions.
     */
    public function test_reload_refreshes_the_monitor_until_logout(): void
    {
        config(['auth.jwt_key' => base64_encode(random_bytes(32)), 'auth.timebox_duration' => 0]);
        $user = User::factory()->create(['password' => 'synthetic-test-password']);
        $headers = ['Origin' => url('/'), 'X-Monitor-Session' => '1'];
        $login = $this->postJson('/api/v1/auth/password/login', [
            'email' => $user->email, 'password' => 'synthetic-test-password',
        ], $headers)->assertOk()->assertJsonMissingPath('refresh_token');
        $cookie = $login->headers->getCookies()[0];
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/api/v1/auth', $cookie->getPath());
        $this->assertDatabaseCount('sessions', 1);
        $before = DB::table('auth_sessions')->value('refresh_token_hash');
        $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->app['session']->forgetDrivers();
        $fresh = $this->postJson('/api/v1/auth/refresh', [], $headers)
            ->assertOk()->assertJsonMissingPath('refresh_token')->json('access_token');
        $this->assertNotSame($login->json('access_token'), $fresh);
        $this->assertNotSame($before, DB::table('auth_sessions')->value('refresh_token_hash'));
        $this->assertDatabaseCount('auth_sessions', 1);
        $this->postJson('/api/v1/auth/logout', [], $headers + ['Authorization' => 'Bearer '.$fresh])
            ->assertNoContent();
        $this->app['session']->forgetDrivers();
        $this->postJson('/api/v1/auth/refresh', [], $headers)->assertUnauthorized();
    }

    /**
     * A browser must explicitly opt in and use the monitor origin.
     */
    public function test_missing_cookie_and_unrelated_origins_do_not_grant_access(): void
    {
        $this->postJson('/api/v1/auth/refresh', [], ['Origin' => 'https://example.invalid', 'X-Monitor-Session' => '1'])
            ->assertForbidden();
        $this->postJson('/api/v1/auth/refresh', [], ['Origin' => url('/'), 'X-Monitor-Session' => '1'])
            ->assertUnauthorized();
        $this->postJson('/api/v1/auth/refresh')->assertUnprocessable()->assertHeaderMissing('Set-Cookie');
    }
}

<?php

namespace App\Modules\Auth;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Manage revocable API sessions and their tokens.
 *
 * @phpstan-type AuthTokens array{
 *     token_type: 'Bearer',
 *     access_token: string,
 *     expires_in: int,
 *     refresh_token: string,
 *     refresh_expires_at: string
 * }
 */
final class AuthSessions
{
    private const ACCESS_SECONDS = 900;

    private const SESSION_DAYS = 7;

    public function __construct(private readonly JwtTokens $tokens) {}

    /**
     * @return AuthTokens
     */
    public function create(User $user): array
    {
        $session = new AuthSession;
        $session->id = (string) Str::uuid();
        $session->user_id = $user->getKey();
        $session->expires_at = now()->addDays(self::SESSION_DAYS);

        return $this->issueTokens($session);
    }

    /**
     * Rotate the refresh secret under a row lock to prevent concurrent reuse.
     *
     * @return AuthTokens|null
     */
    public function refresh(string $refreshToken): ?array
    {
        [$sessionId, $secret] = array_pad(explode('.', $refreshToken, 2), 2, '');

        if (!Str::isUuid($sessionId) || !preg_match('/\A[0-9a-f]{64}\z/', $secret)) {
            return null;
        }

        return DB::transaction(function () use ($sessionId, $secret): ?array {
            $session = $this->activeSession($sessionId)->lockForUpdate()->first();

            if ($session === null
                || $session->expires_at->getTimestamp() <= time()
                || !hash_equals($session->refresh_token_hash, hash('sha256', $secret))) {
                return null;
            }

            return $this->issueTokens($session);
        }, 3);
    }

    /**
     * Resolve a bearer token to the user of an active session.
     */
    public function authenticate(Request $request): ?User
    {
        $token = $request->bearerToken();
        $claims = $token === null ? null : $this->tokens->verify($token);

        if ($claims === null) {
            return null;
        }

        $session = $this->activeSession($claims->sid)
            ->where('user_id', $claims->sub)
            ->with('user')
            ->first();

        if ($session === null || $session->user === null) {
            return null;
        }

        $request->attributes->set(AuthSession::class, $session);

        return $session->user;
    }

    public function revoke(AuthSession $session): void
    {
        AuthSession::query()->whereKey($session->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Invalidate the user's access and refresh tokens after a password change.
     */
    public function revokeForUser(User $user): void
    {
        AuthSession::query()->where('user_id', $user->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * @return Builder<AuthSession>
     */
    private function activeSession(string $id): Builder
    {
        return AuthSession::query()->whereKey($id)->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /**
     * @return AuthTokens
     */
    private function issueTokens(AuthSession $session): array
    {
        $now = time();
        $expiresAt = min($now + self::ACCESS_SECONDS, $session->expires_at->getTimestamp());
        $secret = bin2hex(random_bytes(32));
        $accessToken = $this->tokens->issue($session, $now, $expiresAt);

        $session->refresh_token_hash = hash('sha256', $secret);
        $session->save();

        return [
            'token_type' => 'Bearer',
            'access_token' => $accessToken,
            'expires_in' => $expiresAt - $now,
            'refresh_token' => $session->getKey().'.'.$secret,
            'refresh_expires_at' => $session->expires_at->toIso8601String(),
        ];
    }
}

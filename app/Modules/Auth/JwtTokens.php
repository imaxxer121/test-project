<?php

namespace App\Modules\Auth;

use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use LogicException;
use stdClass;
use UnexpectedValueException;

/**
 * Sign and validate access JWTs for FleetSoft API sessions.
 */
final class JwtTokens
{
    private const ALGORITHM = 'HS256';

    private const AUDIENCE = 'fleetsoft-api';

    public function ready(): bool
    {
        return $this->key() !== null;
    }

    public function issue(AuthSession $session, int $issuedAt, int $expiresAt): string
    {
        $key = $this->key() ?? throw new LogicException('Configure AUTH_JWT_KEY before issuing tokens.');

        return JWT::encode([
            'iss' => config('app.url'),
            'aud' => self::AUDIENCE,
            'sub' => (string) $session->user_id,
            'sid' => $session->getKey(),
            'jti' => (string) Str::uuid(),
            'iat' => $issuedAt,
            'exp' => $expiresAt,
        ], $key, self::ALGORITHM);
    }

    /**
     * Return the verified user and session claims for a FleetSoft access token.
     *
     * @return (stdClass&object{sub: string, sid: string, exp: int})|null
     */
    public function verify(string $token): ?stdClass
    {
        $key = $this->key();

        if ($key === null || strlen($token) > 4096) {
            return null;
        }

        try {
            $claims = JWT::decode($token, new Key($key, self::ALGORITHM));
        } catch (UnexpectedValueException|DomainException) {
            return null;
        }

        if (($claims->iss ?? null) !== config('app.url')
            || ($claims->aud ?? null) !== self::AUDIENCE
            || !is_int($claims->exp ?? null)
            || !is_string($claims->sid ?? null)
            || !Str::isUuid($claims->sid)
            || !is_string($claims->sub ?? null)
            || (int) $claims->sub < 1
            || (string) (int) $claims->sub !== $claims->sub) {
            return null;
        }

        return $claims;
    }

    private function key(): ?string
    {
        $key = base64_decode((string) config('auth.jwt_key'), true);

        return $key !== false && strlen($key) >= 32 ? $key : null;
    }
}

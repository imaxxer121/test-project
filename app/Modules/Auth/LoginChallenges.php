<?php

namespace App\Modules\Auth;

use App\Modules\Auth\Delivery\LoginCodeRequested;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

/**
 * @phpstan-import-type AuthTokens from AuthSessions
 */
final class LoginChallenges
{
    private const TTL_SECONDS = 300;

    private const MAX_ATTEMPTS = 5;

    public function __construct(private readonly AuthSessions $sessions) {}

    /**
     * Create a challenge with an opaque client verifier independent of the delivery link.
     *
     * @return array{challenge_id: string, verifier: string, expires_in: int}
     */
    public function start(AuthChannel $channel): array
    {
        $verifier = bin2hex(random_bytes(32));
        $challenge = new LoginChallenge;
        $challenge->id = (string) Str::uuid();
        $challenge->channel = $channel;
        $challenge->verifier_hash = hash('sha256', $verifier);
        $challenge->expires_at = now()->addSeconds(self::TTL_SECONDS);
        $challenge->save();

        return [
            'challenge_id' => $challenge->getKey(),
            'verifier' => $verifier,
            'expires_in' => self::TTL_SECONDS,
        ];
    }

    /**
     * Reserve one code for the linked identity and release the reservation if delivery fails.
     */
    public function sendTelegramCode(string $challengeId, string $telegramId): void
    {
        $userId = AuthIdentity::query()->where('channel', AuthChannel::Telegram->value)
            ->where('external_id', $telegramId)->value('user_id');

        if ($userId === null) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $digest = $this->codeDigest($challengeId, $code);

        $reserved = DB::transaction(function () use ($challengeId, $userId, $digest): bool {
            $challenge = $this->openChallenge($challengeId);

            if ($challenge === null || $challenge->channel !== AuthChannel::Telegram || $challenge->code_hash !== null
                || ($challenge->user_id !== null && (string) $challenge->user_id !== (string) $userId)) {
                return false;
            }

            $challenge->user_id = $userId;
            $challenge->code_hash = $digest;
            $challenge->save();

            return true;
        }, 3);

        if (!$reserved) {
            return;
        }

        try {
            event(new LoginCodeRequested($telegramId, $code));
        } catch (Throwable $failure) {
            LoginChallenge::query()->whereKey($challengeId)
                ->where('code_hash', $digest)
                ->whereNull('consumed_at')
                ->update(['code_hash' => null]);

            throw $failure;
        }
    }

    /**
     * Consume an eligible challenge and create its session in one transaction.
     *
     * @return AuthTokens|null
     */
    public function verify(string $challengeId, #[SensitiveParameter] string $verifier, #[SensitiveParameter] string $code): ?array
    {
        return DB::transaction(function () use ($challengeId, $verifier, $code): ?array {
            $challenge = $this->openChallenge($challengeId);

            if ($challenge === null || $challenge->code_hash === null
                || !hash_equals($challenge->verifier_hash, hash('sha256', $verifier))) {
                return null;
            }

            if (!hash_equals($challenge->code_hash, $this->codeDigest($challengeId, $code))) {
                $challenge->increment('attempts');

                return null;
            }

            $user = $challenge->user;
            if ($user === null) {
                return null;
            }

            $challenge->consumed_at = now();
            $challenge->code_hash = null;
            $challenge->save();

            return $this->sessions->create($user);
        }, 3);
    }

    /**
     * Only the client holding the verifier can discard a pending challenge.
     */
    public function cancel(string $challengeId, #[SensitiveParameter] string $verifier): void
    {
        LoginChallenge::query()->whereKey($challengeId)
            ->where('verifier_hash', hash('sha256', $verifier))
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'code_hash' => null]);
    }

    private function openChallenge(string $id): ?LoginChallenge
    {
        $challenge = LoginChallenge::query()->whereKey($id)->lockForUpdate()->first();

        if ($challenge === null || $challenge->consumed_at !== null
            || !$challenge->expires_at->isFuture() || $challenge->attempts >= self::MAX_ATTEMPTS) {
            return null;
        }

        return $challenge;
    }

    private function codeDigest(string $challengeId, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', 'auth-code:'.$challengeId.':'.$code, (string) config('app.key'));
    }
}

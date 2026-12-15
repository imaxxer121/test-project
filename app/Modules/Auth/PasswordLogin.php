<?php

namespace App\Modules\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Timebox;
use SensitiveParameter;

/**
 * @phpstan-import-type AuthTokens from AuthSessions
 */
final class PasswordLogin
{
    public function __construct(
        private readonly AuthSessions $sessions,
        private readonly Timebox $timebox,
    ) {}

    /**
     * Verify credentials and issue tokens only if the password hash is still current.
     *
     * @return AuthTokens|null
     */
    public function attempt(string $email, #[SensitiveParameter] string $password): ?array
    {
        return $this->timebox->call(function (Timebox $timebox) use ($email, $password): ?array {
            $user = User::query()->where('email', $email)->first();
            $hash = $user?->getAuthPassword();

            if (!is_string($hash) || str_contains($password, "\0") || !password_verify($password, $hash)) {
                return null;
            }

            $tokens = DB::transaction(function () use ($user, $hash): ?array {
                $locked = User::query()->lockForUpdate()->find($user->getKey());

                if ($locked === null || $locked->getAuthPassword() !== $hash) {
                    return null;
                }

                return $this->sessions->create($locked);
            }, 3);

            if ($tokens !== null) {
                $timebox->returnEarly();
            }

            return $tokens;
        }, (int) config('auth.timebox_duration', 200000));
    }
}

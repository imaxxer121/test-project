<?php

namespace App\Modules\Auth;

use App\Models\User;
use App\Modules\Auth\Delivery\LoginCodeChannel;
use App\Modules\Auth\Delivery\LoginCodeRequested;
use App\Modules\Auth\Delivery\SendLoginCode;
use App\Modules\Auth\Delivery\TelegramLoginCodeChannel;
use App\Modules\Auth\Http\PasswordCredentials;
use App\Modules\Auth\Telegram\HandleTelegramUpdate;
use App\Modules\Auth\Telegram\LinkTelegramIdentity;
use App\Modules\Telegram\TelegramUpdateReceived;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

final class AuthServiceProvider extends ServiceProvider
{
    /**
     * Bind the application's login-code delivery channel.
     */
    public function register(): void
    {
        $this->app->bind(LoginCodeChannel::class, TelegramLoginCodeChannel::class);
    }

    /**
     * Register the guard, delivery subscribers, and authentication rate limits.
     */
    public function boot(): void
    {
        Auth::viaRequest('fleetsoft-jwt', fn (Request $request): ?User => $this->app->make(AuthSessions::class)->authenticate($request));

        Event::listen(LoginCodeRequested::class, SendLoginCode::class);
        Event::listen(TelegramUpdateReceived::class, HandleTelegramUpdate::class);
        RateLimiter::for('auth.start', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('auth.tokens', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('auth.password', function (Request $request): array {
            $email = PasswordCredentials::from($request)['email'] ?? null;
            $limits = [Limit::perMinute(20)->by('ip:'.$request->ip())];

            if (is_string($email) && $email !== '') {
                $limits[] = Limit::perMinute(5)->by('email:'.hash('sha256', Str::lower(trim($email))));
            }

            return $limits;
        });

        $this->commands([LinkTelegramIdentity::class, SetPassword::class]);
    }
}

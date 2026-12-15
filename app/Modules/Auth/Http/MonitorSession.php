<?php

namespace App\Modules\Auth\Http;

use Closure;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opt the same-origin monitor into Laravel sessions without changing ordinary API clients.
 */
final class MonitorSession
{
    /**
     * Serialize refreshes for the same browser while rotating the server-side secret.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->header('X-Monitor-Session') !== '1') {
            return $next($request);
        }

        abort_unless($request->header('Origin') === $request->getSchemeAndHttpHost(), 403);

        $previous = config('session');
        config([
            'session.driver' => 'database',
            'session.encrypt' => true,
            'session.cookie' => 'monitor_session_'.$request->getPort(),
            'session.path' => dirname(route('api.v1.auth.refresh', [], false)),
            'session.domain' => null,
            'session.http_only' => true,
            'session.secure' => $request->isSecure(),
            'session.same_site' => 'strict',
            'session.expire_on_close' => true,
            'session.block' => true,
            'session.block_store' => 'database',
        ]);

        try {
            return app(EncryptCookies::class)->handle($request,
                fn (Request $request): Response => app(StartSession::class)->handle($request, $next));
        } finally {
            config(['session' => $previous]);
        }
    }
}
